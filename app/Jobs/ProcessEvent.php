<?php

namespace App\Jobs;

use App\Ingest\EventIngestor;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\IssueAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Stores one event received by the ingest endpoint. Exceptions thrown here
 * are never reported back to Vedette itself, see SentryEventFilter.
 */
class ProcessEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 30];

    /**
     * @param  string  $payload  The raw event JSON exactly as the SDK sent it.
     * @param  string|null  $eventId  The envelope header event id; SDKs often leave it out of the payload.
     */
    public function __construct(
        public int $projectId,
        public string $payload,
        public ?string $eventId = null,
    ) {
        $this->onQueue(config('vedette.ingest.queue'));
    }

    public function handle(EventIngestor $ingestor): void
    {
        $project = Project::query()->find($this->projectId);

        if ($project === null) {
            return;
        }

        $payload = json_decode($this->payload, true);

        if (! is_array($payload) || array_is_list($payload)) {
            return;
        }

        if ($this->eventId !== null && ! isset($payload['event_id'])) {
            $payload = ['event_id' => $this->eventId] + $payload;
        }

        $result = $ingestor->ingest($project, $payload);

        if ($result !== null && ($result->isNewIssue || $result->isRegression)) {
            $this->alert($result->issue, $result->isRegression, $result->event);
        }
    }

    protected function alert(Issue $issue, bool $isRegression, Event $event): void
    {
        if (! config('vedette.alerts.enabled')) {
            return;
        }

        $throttleKey = "vedette:issue-alert:{$issue->id}";

        if (! Cache::add($throttleKey, true, now()->addMinutes(config('vedette.alerts.throttle_minutes')))) {
            return;
        }

        Notification::send(User::query()->receivingAlerts()->get(), new IssueAlert($issue, $isRegression, $event));
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['ingest', 'project:'.$this->projectId];
    }
}
