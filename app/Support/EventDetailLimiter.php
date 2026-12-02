<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Issue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Keeps the details (the payload) of only an issue's latest events.
 *
 * The payload is nearly all of the space an event uses, and the events of
 * one issue are near copies of each other. Events past the limit keep their
 * row, so counts, charts and spike detection are unaffected; only their
 * payload is emptied.
 */
class EventDetailLimiter
{
    /**
     * Events looked at just past the limit after each ingest. One is enough
     * while the limit is steady; the rest absorbs events stored out of order.
     */
    protected const AFTER_INGEST = 25;

    public function __construct(protected Settings $settings) {}

    /**
     * Run after an event is stored, inside the ingest transaction. Costs two
     * small queries, and nothing until the issue is over the limit.
     */
    public function afterIngest(Issue $issue): void
    {
        $keep = $this->settings->eventDetailsPerIssue();

        if ($keep === 0 || $issue->times_seen <= $keep) {
            return;
        }

        $ids = $this->newestFirst($issue->id)->skip($keep)->take(self::AFTER_INGEST)->pluck('id');

        if ($ids->isNotEmpty()) {
            Event::query()->whereKey($ids)->whereNotNull('payload')->update(['payload' => null]);
        }
    }

    /**
     * Bring every issue down to the limit, for the daily clean up. This is
     * what applies a lowered limit to events that are already stored.
     *
     * @return int How many events lost their details.
     */
    public function trimAll(int $chunk = 5000): int
    {
        $keep = $this->settings->eventDetailsPerIssue();
        $emptied = 0;

        if ($keep === 0) {
            return 0;
        }

        Issue::query()->where('times_seen', '>', $keep)->select('id')->chunkById(500, function (Collection $issues) use ($keep, $chunk, &$emptied): void {
            foreach ($issues as $issue) {
                $emptied += $this->trimIssue($issue->id, $keep, $chunk);
            }
        });

        return $emptied;
    }

    protected function trimIssue(int $issueId, int $keep, int $chunk): int
    {
        // The newest event that is past the limit; it and everything older
        // lose their details.
        $first = $this->newestFirst($issueId)->skip($keep)->first(['id', 'received_at']);
        $emptied = 0;

        if ($first === null) {
            return 0;
        }

        do {
            $ids = Event::query()
                ->where('issue_id', $issueId)
                ->whereNotNull('payload')
                ->where(fn (Builder $query) => $query
                    ->where('received_at', '<', $first->received_at)
                    ->orWhere(fn (Builder $query) => $query->where('received_at', $first->received_at)->where('id', '<=', $first->id)))
                ->orderBy('id')
                ->limit($chunk)
                ->pluck('id');

            $emptied += $ids->isEmpty() ? 0 : Event::query()->whereKey($ids)->update(['payload' => null]);
        } while ($ids->count() === $chunk);

        return $emptied;
    }

    /**
     * An issue's events in the order the issue page steps through them,
     * which the (issue_id, received_at) index serves directly.
     *
     * @return Builder<Event>
     */
    protected function newestFirst(int $issueId): Builder
    {
        return Event::query()->where('issue_id', $issueId)->latest('received_at')->latest('id');
    }
}
