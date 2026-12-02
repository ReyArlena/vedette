<?php

namespace App\Jobs;

use App\Support\EventDetailLimiter;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Applies the per issue limit on event details to the events already stored,
 * so lowering it on the Settings page frees the space without waiting for
 * new events or the daily clean up.
 *
 * It works for a bounded time and then queues itself for the rest, so a
 * large database never runs into the worker timeout. Only one job per
 * starting point is ever waiting; the limit is read when the job runs, so a
 * waiting job always applies the latest value. Once every issue is done and
 * something was emptied, OptimizeEventsTable hands the space back.
 */
class TrimEventDetails implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * Seconds before a lost job's place in the queue can be taken again.
     */
    public int $uniqueFor = 3600;

    /**
     * @param  int  $afterIssueId  Issues up to this id are already done.
     * @param  int  $seconds  How long one job works before handing over.
     * @param  int  $emptied  Events emptied by the jobs before this one.
     */
    public function __construct(
        public int $afterIssueId = 0,
        public int $seconds = 30,
        public int $emptied = 0,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->afterIssueId;
    }

    public function handle(EventDetailLimiter $details): void
    {
        $result = $details->trim($this->afterIssueId, $this->seconds);
        $emptied = $this->emptied + $result['emptied'];

        if ($result['resume_after'] !== null) {
            self::dispatch($result['resume_after'], $this->seconds, $emptied);
        } elseif ($emptied > 0) {
            OptimizeEventsTable::dispatch();
        }
    }
}
