<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Issue;

/**
 * Deletes events past the retention window, and the issues left without
 * events. Used by the daily vedette:prune and, when the window is shortened
 * on the Settings page, by the PruneEvents job.
 */
class EventPruner
{
    /**
     * Events are deleted oldest first in bounded batches by id, so no single
     * query locks a large part of the events table. With $seconds it stops
     * once that long has passed; calling it again carries on.
     *
     * @return array{events: int, issues: int, finished: bool} finished is false when time ran out with events left.
     */
    public function prune(int $days, ?int $seconds = null, int $chunk = 5000): array
    {
        $cutoff = now()->subDays($days);
        $deadline = $seconds === null ? null : microtime(true) + $seconds;
        $events = 0;

        do {
            $ids = Event::query()
                ->where('received_at', '<', $cutoff)
                ->orderBy('id')
                ->limit($chunk)
                ->pluck('id');

            $events += $ids->isEmpty() ? 0 : Event::query()->whereKey($ids)->delete();
            $more = $ids->count() === $chunk;

            if ($more && $deadline !== null && microtime(true) >= $deadline) {
                return ['events' => $events, 'issues' => 0, 'finished' => false];
            }
        } while ($more);

        $issues = Issue::query()
            ->where('last_seen', '<', $cutoff)
            ->whereDoesntHave('events')
            ->delete();

        return ['events' => $events, 'issues' => $issues, 'finished' => true];
    }
}
