<?php

namespace App\Jobs;

use App\Support\EventPruner;
use App\Support\Settings;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Deletes the events past the retention window as soon as the window is
 * shortened on the Settings page, instead of at the next daily clean up.
 *
 * Like TrimEventDetails it works for a bounded time and then queues itself
 * for the rest. Only one is ever waiting, and the window is read when the
 * job runs, so a waiting job always applies the latest value. Once nothing
 * is left and something was deleted, OptimizeEventsTable hands the space
 * back.
 */
class PruneEvents implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * Seconds before a lost job's place in the queue can be taken again.
     */
    public int $uniqueFor = 3600;

    /**
     * @param  int  $seconds  How long one job works before handing over.
     * @param  int  $deleted  Events deleted by the jobs before this one.
     * @param  int  $chunk  Rows deleted per query.
     */
    public function __construct(
        public int $seconds = 30,
        public int $deleted = 0,
        public int $chunk = 5000,
    ) {}

    public function handle(Settings $settings, EventPruner $pruner): void
    {
        $days = $settings->retentionDays();

        if ($days === 0) {
            return;
        }

        $result = $pruner->prune($days, $this->seconds, $this->chunk);
        $deleted = $this->deleted + $result['events'];

        if (! $result['finished']) {
            self::dispatch($this->seconds, $deleted, $this->chunk);
        } elseif ($deleted > 0) {
            OptimizeEventsTable::dispatch();
        }
    }
}
