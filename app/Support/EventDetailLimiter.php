<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Issue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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
     * Bring every issue down to the limit, for the daily clean up.
     *
     * @return int How many events lost their details.
     */
    public function trimAll(int $chunk = 5000): int
    {
        return $this->trim(chunk: $chunk)['emptied'];
    }

    /**
     * Bring issues down to the limit, in id order. This is what applies a
     * lowered limit to events that are already stored. With $seconds it
     * stops once that long has passed and says where to carry on.
     *
     * @param  int  $afterIssueId  Skip issues up to this id.
     * @return array{emptied: int, resume_after: int|null} resume_after is null once every issue is done.
     */
    public function trim(int $afterIssueId = 0, ?int $seconds = null, int $chunk = 5000): array
    {
        $keep = $this->settings->eventDetailsPerIssue();
        $deadline = $seconds === null ? null : microtime(true) + $seconds;
        $emptied = 0;

        if ($keep === 0) {
            return ['emptied' => 0, 'resume_after' => null];
        }

        do {
            $issueIds = Issue::query()
                ->where('id', '>', $afterIssueId)
                ->where('times_seen', '>', $keep)
                ->orderBy('id')
                ->limit(500)
                ->pluck('id');

            foreach ($issueIds as $issueId) {
                $finished = $this->trimIssue($issueId, $keep, $chunk, $deadline, $emptied);

                // An unfinished issue is picked up again; the events it has
                // already emptied are skipped.
                if (! $finished) {
                    return ['emptied' => $emptied, 'resume_after' => $issueId - 1];
                }

                $afterIssueId = $issueId;

                if ($deadline !== null && microtime(true) >= $deadline) {
                    return ['emptied' => $emptied, 'resume_after' => $issueId];
                }
            }
        } while ($issueIds->count() === 500);

        return ['emptied' => $emptied, 'resume_after' => null];
    }

    /**
     * Rebuild the events table so the space of emptied events goes back to
     * the disk. MariaDB and MySQL only reuse that space otherwise; their
     * rebuild keeps the table readable and writable while it runs. Other
     * databases are left alone, as theirs would lock the table.
     *
     * @return bool Whether the table was rebuilt.
     */
    public function reclaimSpace(): bool
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        $connection->select('OPTIMIZE TABLE '.$connection->getQueryGrammar()->wrapTable('events'));

        return true;
    }

    /**
     * @return bool False when the deadline passed before the issue was done.
     */
    protected function trimIssue(int $issueId, int $keep, int $chunk, ?float $deadline, int &$emptied): bool
    {
        // The newest event that is past the limit; it and everything older
        // lose their details.
        $first = $this->newestFirst($issueId)->skip($keep)->first(['id', 'received_at']);

        if ($first === null) {
            return true;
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
            $more = $ids->count() === $chunk;

            if ($more && $deadline !== null && microtime(true) >= $deadline) {
                return false;
            }
        } while ($more);

        return true;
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
