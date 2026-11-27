<?php

namespace App\Jobs;

use App\Models\Issue;
use App\Support\AlertDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Runs when an issue's spike alert pause ends, see AlertDispatcher.
 */
class CheckIssueSpike implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $issueId,
        public int $mutedAt,
        public int $lastEventId,
    ) {
        $this->onQueue(config('vedette.alerts.queue'));
    }

    public function handle(AlertDispatcher $alerts): void
    {
        $issue = Issue::query()->find($this->issueId);

        if ($issue !== null) {
            $alerts->followUpSpike($issue, CarbonImmutable::createFromTimestamp($this->mutedAt), $this->lastEventId);
        }
    }
}
