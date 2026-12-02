<?php

namespace App\Notifications;

use App\Enums\AlertReason;
use App\Filament\Resources\Issues\IssueResource;
use App\Http\Controllers\MagicLinkController;
use App\Models\Event;
use App\Models\Issue;
use App\Models\User;
use App\Support\EventPresenter;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

/**
 * Sent when an issue is new, comes back after being resolved, or spikes.
 *
 * Queued: if the issue, its project or the recipient is deleted before the
 * email goes out, the job is dropped instead of failing.
 */
#[DeleteWhenMissingModels]
class IssueAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  Event|null  $event  The event that triggered the alert; defaults to the issue's latest.
     * @param  string|null  $detail  Extra context shown under the title, e.g. "12 events in the last 10 minutes".
     * @param  bool  $manual  Asked for by a person ("Email me"), so it goes out whatever the alert settings say.
     */
    public function __construct(
        public Issue $issue,
        public AlertReason $reason = AlertReason::NewIssue,
        public ?Event $event = null,
        public ?string $detail = null,
        public bool $manual = false,
    ) {}

    /**
     * Checked when the email is about to go out, not when it was queued, so
     * switching alerts off also stops the emails already waiting to be sent.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($this->manual) {
            return true;
        }

        $settings = app(Settings::class);

        return $settings->alertsEnabled()
            && ($this->reason !== AlertReason::Spike || $settings->spikeAlertsEnabled());
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @return array<string, string>
     */
    public function viaQueues(): array
    {
        return ['mail' => config('vedette.alerts.queue')];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $issue = $this->issue->loadMissing('project:id,name');
        $message = (new MailMessage)
            ->subject("[{$issue->project->name}] {$this->reason->label()}: ".Str::limit($issue->title, 120))
            ->view(['html' => 'mail.issue-alert', 'text' => 'mail.issue-alert-text'], $this->viewData($notifiable));

        if ($this->reason->isUrgent()) {
            // Flag as important: X-Priority for most clients, Importance for Outlook.
            $message->priority(1)->withSymfonyMessage(function (Email $email): void {
                $email->getHeaders()->addTextHeader('Importance', 'high');
            });
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(?object $notifiable = null): array
    {
        $event = $this->event ?? $this->issue->events()->latest('received_at')->latest('id')->first();
        $presenter = $event ? new EventPresenter($event) : null;
        $request = $presenter?->request();
        $contexts = $presenter?->contexts() ?? [];

        return [
            'issue' => $this->issue,
            'kind' => $this->reason->label(),
            'color' => $this->reason->color(),
            'detail' => $this->detail,
            // Users get a signed link that logs them in; anyone else the plain URL.
            'issueUrl' => $notifiable instanceof User
                ? MagicLinkController::urlFor($this->issue, $notifiable)
                : IssueResource::getUrl('view', ['record' => $this->issue], panel: 'admin'),
            'requestUrl' => $request['url'] ?? null,
            'requestMethod' => $request['method'] ?? null,
            'requestLink' => $presenter?->linkableRequestUrl(),
            'location' => $request === null ? $this->transaction($event) : null,
            'tables' => array_filter([
                'Tags' => $presenter?->tags() ?? [],
                'OS' => $contexts['os'] ?? [],
                'Runtime' => $contexts['runtime'] ?? [],
            ]),
        ];
    }

    /**
     * The route, command or job name the SDK recorded, for events without a request.
     */
    protected function transaction(?Event $event): ?string
    {
        $transaction = $event?->payload['transaction'] ?? null;

        return is_string($transaction) && $transaction !== '' ? $transaction : null;
    }
}
