<?php

namespace App\Filament\Resources\Issues\Pages;

use App\Enums\AlertReason;
use App\Enums\IssueStatus;
use App\Filament\Resources\Issues\IssueResource;
use App\Models\Event;
use App\Models\Issue;
use App\Notifications\IssueAlert;
use App\Support\EventPresenter;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Notification;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * @property-read Issue $record
 */
class ViewIssue extends ViewRecord
{
    protected static string $resource = IssueResource::class;

    /**
     * The event being shown; null means the latest one.
     */
    #[Url(as: 'event', history: true)]
    public ?int $eventId = null;

    public function getTitle(): string|Htmlable
    {
        return $this->record->title;
    }

    public function getSubheading(): ?string
    {
        return $this->record->culprit;
    }

    /**
     * Issues > <project> > View, with the project linking to its issue list.
     *
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        $project = $this->record->project;

        return [
            IssueResource::getUrl('index') => 'Issues',
            IssueResource::urlForProject($project) => $project->name,
            'View',
        ];
    }

    #[Computed]
    public function currentEvent(): ?Event
    {
        $event = $this->eventId === null
            ? null
            : $this->record->events()->whereKey($this->eventId)->first();

        return $event ?? $this->record->events()->latest('received_at')->latest('id')->first();
    }

    #[Computed]
    public function presenter(): ?EventPresenter
    {
        return $this->currentEvent ? new EventPresenter($this->currentEvent) : null;
    }

    /**
     * Ids of the newest, newer, older and oldest events around the current
     * one, using the (issue_id, received_at) index. Only ids are loaded.
     *
     * Stepping back stops at the oldest event that still has its details,
     * see EventDetailLimiter.
     *
     * @return array{newest: int|null, newer: int|null, older: int|null, oldest: int|null, position: int, total: int, kept: int}
     */
    #[Computed]
    public function eventNavigation(): array
    {
        $current = $this->currentEvent;

        // times_seen is the lifetime count and costs nothing to read. Once an
        // issue is old enough to have had events pruned, count what is stored
        // so "Event 3 of 12" matches the events that can be opened.
        $settings = app(Settings::class);
        $retentionDays = $settings->retentionDays();
        $kept = $settings->eventDetailsPerIssue();
        $mayBePruned = $retentionDays > 0 && $this->record->first_seen->lt(now()->subDays($retentionDays));
        $total = $mayBePruned ? $this->record->events()->count() : $this->record->times_seen;

        if ($current === null) {
            return ['newest' => null, 'newer' => null, 'older' => null, 'oldest' => null, 'position' => 0, 'total' => 0, 'kept' => $kept];
        }

        // The oldest event inside the limit, found by reading that many
        // index entries; null while every event keeps its details.
        $floor = $kept > 0
            ? $this->record->events()->latest('received_at')->latest('id')->skip($kept - 1)->first(['id', 'received_at'])
            : null;

        $newer = fn () => $this->record->events()
            ->where(fn ($query) => $query
                ->where('received_at', '>', $current->received_at)
                ->orWhere(fn ($query) => $query->where('received_at', $current->received_at)->where('id', '>', $current->id)));

        $older = fn () => $this->record->events()
            ->where(fn ($query) => $query
                ->where('received_at', '<', $current->received_at)
                ->orWhere(fn ($query) => $query->where('received_at', $current->received_at)->where('id', '<', $current->id)))
            ->when($floor, fn ($query) => $query->where(fn ($query) => $query
                ->where('received_at', '>', $floor->received_at)
                ->orWhere(fn ($query) => $query->where('received_at', $floor->received_at)->where('id', '>=', $floor->id))));

        $newerCount = $newer()->count();

        return [
            'newest' => $newerCount > 0 ? $this->record->events()->latest('received_at')->latest('id')->value('id') : null,
            'newer' => $newer()->oldest('received_at')->oldest('id')->value('id'),
            'older' => $older()->latest('received_at')->latest('id')->value('id'),
            'oldest' => $floor?->id ?? $this->record->events()->oldest('received_at')->oldest('id')->value('id'),
            'position' => $newerCount + 1,
            'total' => max($total, $newerCount + 1),
            'kept' => $kept,
        ];
    }

    public function showEvent(?int $eventId): void
    {
        $this->eventId = $eventId;

        unset($this->currentEvent, $this->presenter, $this->eventNavigation);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resolve')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (): bool => $this->record->status !== IssueStatus::Resolved)
                ->action(fn () => $this->record->resolve()),
            Action::make('ignore')
                ->icon(Heroicon::OutlinedEyeSlash)
                ->color('gray')
                ->visible(fn (): bool => $this->record->status === IssueStatus::Unresolved)
                ->action(fn () => $this->record->ignore()),
            Action::make('unresolve')
                ->label('Mark unresolved')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (): bool => $this->record->status !== IssueStatus::Unresolved)
                ->action(fn () => $this->record->unresolve()),
            Action::make('email')
                ->label('Email me')
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('gray')
                ->tooltip('Send yourself the alert email for the event shown')
                ->action(function (): void {
                    Notification::sendNow(auth()->user(), new IssueAlert($this->record, AlertReason::NewIssue, $this->currentEvent));

                    FilamentNotification::make()
                        ->title('Alert email sent to '.auth()->user()->email)
                        ->success()
                        ->send();
                }),
            DeleteAction::make()
                ->label('Delete issue')
                ->modalDescription('This also deletes all of the issue\'s events. If the error happens again it comes back as a new issue.'),
        ];
    }
}
