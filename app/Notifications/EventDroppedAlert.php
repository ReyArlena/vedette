<?php

namespace App\Notifications;

use App\Filament\Pages\Settings;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use App\Support\Settings as AppSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Number;

/**
 * Sent when an event was not stored because its payload was over the
 * maximum event size.
 */
#[DeleteWhenMissingModels]
class EventDroppedAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $hints  Details read from the payload, label => value.
     * @param  int  $othersDropped  Other events dropped for this project since the previous notice.
     */
    public function __construct(
        public Project $project,
        public int $bytes,
        public int $limitBytes,
        public array $hints = [],
        public int $othersDropped = 0,
    ) {}

    /**
     * Checked when the email is about to go out, not when it was queued, so
     * switching alerts off also stops the emails already waiting to be sent.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return app(AppSettings::class)->alertsEnabled();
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
        $size = Number::fileSize($this->bytes, precision: 1);

        return (new MailMessage)
            ->subject("[{$this->project->name}] Event dropped: too large ({$size})")
            ->view(['html' => 'mail.event-dropped', 'text' => 'mail.event-dropped-text'], [
                'project' => $this->project,
                'size' => $size,
                'limit' => Number::fileSize($this->limitBytes, precision: 1),
                'hints' => $this->hints,
                'othersDropped' => $this->othersDropped,
                'settingsUrl' => Settings::getUrl(panel: 'admin'),
                'projectUrl' => ProjectResource::getUrl('view', ['record' => $this->project], panel: 'admin'),
            ]);
    }
}
