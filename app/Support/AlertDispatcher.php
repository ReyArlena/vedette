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
 * - New and regressed issues email once, then wait out a per-issue cooldown.
 * - An issue that gets busy (threshold events within the window) sends one
 *   spike email and its spike alerts pause for the mute period. When the
 *   pause ends, a follow-up check sends one more spike email if the issue is
 *   still busy, otherwise it unmutes.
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

        if ($result->isNewIssue || $result->isRegression) {
            $this->alertUnlessCoolingDown(
                $result->issue,
                $result->isRegression ? AlertReason::Regression : AlertReason::NewIssue,
                $result->event,
            );
        }

        $this->checkForSpike($result->issue, $result->event);
    }

    protected function alertUnlessCoolingDown(Issue $issue, AlertReason $reason, Event $event): void
    {
        $cooldown = now()->addMinutes($this->settings->alertCooldownMinutes());

        if (Cache::add("vedette:issue-alert:{$issue->id}", true, $cooldown)) {
            $this->send($issue, $reason, $event);
        }
    }

    protected function checkForSpike(Issue $issue, Event $event): void
    {
        if (! $this->spikeAlertsApplyTo($issue)) {
            return;
        }

        // While muted, a busy issue costs one cache lookup per event.
        if (Cache::has(static::muteKey($issue))) {
            return;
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
            return;
        }

        $mutedAt = now();

        // Only the first worker to see the spike sends the email.
        if (! $this->mute($issue, $mutedAt, $event->id)) {
            return;
        }

        $count = Event::query()
            ->where('issue_id', $issue->id)
            ->where('received_at', '>=', now()->subMinutes($window))
            ->count();

        $this->send($issue, AlertReason::Spike, $event, $this->eventsIn($count, $window));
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
