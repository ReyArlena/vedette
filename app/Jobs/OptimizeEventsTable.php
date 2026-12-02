<?php

namespace App\Jobs;

use App\Support\EventDetailLimiter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Rebuilds the events table once TrimEventDetails has emptied events or
 * PruneEvents has deleted them, so the space they used goes back to the
 * disk instead of only being reused.
 *
 * A rebuild can outlast the queue's retry_after, at which point the queue
 * hands the job out a second time. That second attempt finds the rebuild
 * still going and is dropped, so the table is never rebuilt twice at once.
 */
class OptimizeEventsTable implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 2;

    public int $maxExceptions = 1;

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('events'))->dontRelease()->expireAfter($this->timeout)];
    }

    public function handle(EventDetailLimiter $details): void
    {
        $details->reclaimSpace();
    }
}
