<?php

namespace App\Notifications;

use App\Filament\Resources\Issues\IssueResource;
use App\Models\Issue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Sent when an issue is seen for the first time or comes back after being resolved.
 */
class IssueAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Issue $issue,
        public bool $isRegression = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $issue = $this->issue->loadMissing('project:id,name');
        $kind = $this->isRegression ? 'Regression' : 'New issue';

        $message = (new MailMessage)
            ->subject("[{$issue->project->name}] {$kind}: ".Str::limit($issue->title, 120))
            ->greeting($this->isRegression ? 'A resolved issue is happening again' : 'A new issue was reported')
            ->line("**{$issue->title}**");

        if ($issue->culprit !== null) {
            $message->line("`{$issue->culprit}`");
        }

        return $message
            ->line("Project: {$issue->project->name}")
            ->line('Level: '.$issue->level->getLabel())
            ->action('View issue', IssueResource::getUrl('view', ['record' => $issue], panel: 'admin'));
    }
}
