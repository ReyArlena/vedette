<?php

namespace App\Jobs;

use App\Models\Project;
use App\Models\User;
use App\Notifications\EventDroppedAlert;
use App\Support\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Tells users that an event was dropped for being over the size limit.
 *
 * Queued by the ingest endpoint so the request itself stays cheap. Each
 * project emails at most once per notice window; drops in between are
 * counted and mentioned in the next email.
 */
class ReportDroppedEvent implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $hints  What could be read from the payload without decoding it.
     */
    public function __construct(
        public int $projectId,
        public int $bytes,
        public int $limitBytes,
        public array $hints = [],
    ) {
        $this->onQueue(config('vedette.alerts.queue'));
    }

    public function handle(Settings $settings): void
    {
        $project = Project::query()->find($this->projectId);

        if ($project === null || ! $settings->alertsEnabled()) {
            return;
        }

        $countKey = "vedette:dropped-events:{$project->id}";

        Cache::add($countKey, 0, now()->addDay());
        $dropped = (int) Cache::increment($countKey);

        $window = now()->addMinutes(max(1, (int) config('vedette.alerts.dropped_notice_minutes')));

        if (! Cache::add("vedette:dropped-notice:{$project->id}", true, $window)) {
            return;
        }

        Cache::forget($countKey);

        Log::warning('Dropped an event over the size limit.', [
            'project' => $project->name,
            'bytes' => $this->bytes,
            'limit_bytes' => $this->limitBytes,
        ] + $this->hints);

        $users = User::query()->receivingAlerts()->get();

        if ($users->isNotEmpty()) {
            Notification::send($users, new EventDroppedAlert($project, $this->bytes, $this->limitBytes, $this->hints, max(0, $dropped - 1)));
        }
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['ingest', 'dropped', 'project:'.$this->projectId];
    }
}
