<?php

namespace App\Support;

use App\Enums\AlertReason;
use App\Enums\IssueStatus;
use App\Ingest\IngestResult;
use App\Jobs\CheckIssueSpike;
use App\Models\Event;
use App\Models\Issue;
use App\Models\User;
use App\Notifications\IssueAlert;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Decides which alert emails an ingested event causes.
 *
 * - A new issue emails once. A regression (a resolved issue happening
 *   again) always emails; it can only recur after someone resolves it again.
 * - An issue that gets busy (threshold events within the window) sends one
 *   spike email and its spike alerts pause for the mute period. When the
 *   pause ends, a follow-up check sends one more spike email if the issue is
 *   still busy, otherwise it unmutes.
 * - An unresolved issue that is still happening long after its last email
 *   (24 hours by default) sends one "still occurring" reminder.
 *
 * Everything is keyed by issue, which is one error in one project, so a busy
 * issue never silences other errors or other projects.
 */
class AlertDispatcher
{
    public function __construct(protected Settings $settings) {}

    public function handle(IngestResult $result): void
    {
        if (! $this->settings->alertsEnabled()) {
            return;
        }

        $sent = false;

        if ($result->isNewIssue || $result->isRegression) {
            $this->send(
                $result->issue,
                $result->isRegression ? AlertReason::Regression : AlertReason::NewIssue,
                $result->event,
            );

            $sent = true;
        }

        $sent = $this->checkForSpike($result->issue, $result->event) || $sent;

        if (! $sent) {
            $this->remindIfStillOccurring($result->issue, $result->event);
        }
    }

    /**
     * An unresolved issue that keeps happening long after its last email
     * gets one reminder, so a missed first email is not the last word.
     * Triggered by an event, so an issue that has gone quiet never nags.
     */
    protected function remindIfStillOccurring(Issue $issue, Event $event): void
    {
        $hours = $this->settings->reminderHours();

        if ($hours === 0 || $issue->status !== IssueStatus::Unresolved) {
            return;
        }

        $lastAlert = $issue->last_alerted_at ?? $issue->first_seen;
        $cutoff = now()->subHours($hours);

        // Nearly every event stops here, with no query.
        if ($lastAlert->gt($cutoff)) {
            return;
        }

        // Several workers may see the overdue issue at once; the conditional
        // update lets exactly one of them claim the reminder.
        $claimed = Issue::query()
            ->whereKey($issue->id)
            ->where('status', IssueStatus::Unresolved)
            ->where(fn ($query) => $query
                ->where('last_alerted_at', '<=', $cutoff)
                ->orWhere(fn ($query) => $query->whereNull('last_alerted_at')->where('first_seen', '<=', $cutoff)))
            ->update(['last_alerted_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $count = Event::query()
            ->where('issue_id', $issue->id)
            ->where('received_at', '>', $lastAlert)
            ->count();

        $detail = number_format($count).' '.str('event')->plural($count).' since the last email '.$lastAlert->diffForHumans();

        $this->send($issue, AlertReason::StillOccurring, $event, $detail);
    }

    /**
     * @return bool Whether a spike email was sent for this event.
     */
    protected function checkForSpike(Issue $issue, Event $event): bool
    {
        if (! $this->spikeAlertsApplyTo($issue)) {
            return false;
        }

        // While muted, a busy issue costs one cache lookup per event.
        if (Cache::has(static::muteKey($issue))) {
            return false;
        }

        $threshold = $this->settings->spikeThreshold();
        $window = $this->settings->spikeWindowMinutes();

        $recentEvents = Event::query()
            ->where('issue_id', $issue->id)
            ->where('received_at', '>=', now()->subMinutes($window))
            ->take($threshold)
            ->pluck('id')
            ->count();

        if ($recentEvents < $threshold) {
            return false;
        }

        $mutedAt = now();

        // Only the first worker to see the spike sends the email.
        if (! $this->mute($issue, $mutedAt, $event->id)) {
            return false;
        }

        $count = Event::query()
            ->where('issue_id', $issue->id)
            ->where('received_at', '>=', now()->subMinutes($window))
            ->count();

        $this->send($issue, AlertReason::Spike, $event, $this->eventsIn($count, $window));

        return true;
    }

    /**
     * Run when an issue's spike pause ends. Events after $lastEventId are
     * the ones that arrived during the pause.
     */
    public function followUpSpike(Issue $issue, CarbonInterface $mutedAt, int $lastEventId): void
    {
        if (! $this->settings->alertsEnabled() || ! $this->spikeAlertsApplyTo($issue)) {
            Cache::forget(static::muteKey($issue));

            return;
        }

        $count = Event::query()
            ->where('issue_id', $issue->id)
            ->where('id', '>', $lastEventId)
            ->count();

        if ($count < $this->settings->spikeThreshold()) {
            Cache::forget(static::muteKey($issue));

            return;
        }

        $minutes = max(1, (int) round($mutedAt->diffInMinutes(now())));

        $latest = $issue->events()->latest('id')->first();

        $this->mute($issue, now(), $latest->id, replace: true);

        $this->send($issue, AlertReason::Spike, $latest, $this->eventsIn($count, $minutes));
    }

    public static function muteKey(Issue $issue): string
    {
        return "vedette:issue-spike-mute:{$issue->id}";
    }

    /**
     * Mute the issue's spike alerts and schedule the check for when the
     * mute ends. The cache entry outlives the mute slightly so the follow-up
     * job, not the expiry, decides when spike alerts resume.
     */
    protected function mute(Issue $issue, CarbonInterface $mutedAt, int $lastEventId, bool $replace = false): bool
    {
        $minutes = $this->settings->spikeMuteMinutes();
        $expires = $mutedAt->copy()->addMinutes($minutes + 5);

        if ($replace) {
            Cache::put(static::muteKey($issue), $mutedAt->getTimestamp(), $expires);
        } elseif (! Cache::add(static::muteKey($issue), $mutedAt->getTimestamp(), $expires)) {
            return false;
        }

        CheckIssueSpike::dispatch($issue->id, $mutedAt->getTimestamp(), $lastEventId)
            ->delay($mutedAt->copy()->addMinutes($minutes));

        return true;
    }

    protected function spikeAlertsApplyTo(Issue $issue): bool
    {
        return $this->settings->spikeAlertsEnabled() && $issue->status !== IssueStatus::Ignored;
    }

    protected function send(Issue $issue, AlertReason $reason, ?Event $event, ?string $detail = null): void
    {
        // Every alert restarts the "still occurring" reminder clock.
        Issue::query()->whereKey($issue->id)->update(['last_alerted_at' => now()]);

        $users = User::query()->receivingAlerts()->get();

        if ($users->isNotEmpty()) {
            Notification::send($users, new IssueAlert($issue, $reason, $event, $detail));
        }
    }

    protected function eventsIn(int $count, int $minutes): string
    {
        return number_format($count).' '.str('event')->plural($count).' in the last '.$minutes.' '.str('minute')->plural($minutes);
    }
}
