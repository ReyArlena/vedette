<?php

namespace App\Ingest;

use App\Enums\IssueStatus;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Stores one event payload and folds it into its issue.
 */
class EventIngestor
{
    public function __construct(protected Fingerprinter $fingerprinter) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return IngestResult|null Null when the event was already stored.
     */
    public function ingest(Project $project, array $payload): ?IngestResult
    {
        $summary = new EventSummary($payload);
        $eventId = $summary->eventId();
        $fingerprint = $this->fingerprinter->fingerprint($summary);
        $receivedAt = now();

        try {
            return $this->store($project, $payload, $summary, $eventId, $fingerprint, $receivedAt);
        } catch (UniqueConstraintViolationException) {
            // The same event arrived twice at once; the other copy won.
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function store(Project $project, array $payload, EventSummary $summary, string $eventId, string $fingerprint, CarbonInterface $receivedAt): ?IngestResult
    {
        return DB::transaction(function () use ($project, $payload, $summary, $eventId, $fingerprint, $receivedAt): ?IngestResult {
            $alreadyStored = Event::query()
                ->where('project_id', $project->id)
                ->where('event_id', $eventId)
                ->exists();

            if ($alreadyStored) {
                return null;
            }

            $issue = Issue::query()->createOrFirst(
                ['project_id' => $project->id, 'fingerprint' => $fingerprint],
                [
                    'title' => $summary->title(),
                    'culprit' => $summary->culprit(),
                    'level' => $summary->level(),
                    'first_seen' => $receivedAt,
                    'last_seen' => $receivedAt,
                ],
            );

            $isNew = $issue->wasRecentlyCreated;

            $issue = Issue::query()->lockForUpdate()->findOrFail($issue->id);

            $regressed = $issue->status === IssueStatus::Resolved;

            $issue->fill([
                'title' => $summary->title(),
                'culprit' => $summary->culprit(),
                'level' => $summary->level(),
                'times_seen' => $issue->times_seen + 1,
                'last_seen' => $receivedAt->max($issue->last_seen),
                'last_release' => $summary->release() ?? $issue->last_release,
            ]);

            if ($regressed) {
                $issue->status = IssueStatus::Unresolved;
                $issue->resolved_at = null;
            }

            $issue->save();

            $event = $issue->events()->create([
                'project_id' => $project->id,
                'event_id' => $eventId,
                'level' => $summary->level(),
                'environment' => $summary->environment(),
                'release' => $summary->release(),
                'platform' => $summary->platform(),
                'occurred_at' => $summary->occurredAt(),
                'received_at' => $receivedAt,
                'payload' => $payload,
            ]);

            return new IngestResult($issue, $event, $isNew, $regressed);
        });
    }
}
