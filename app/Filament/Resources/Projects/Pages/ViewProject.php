<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Issues\IssueResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Jobs\FetchProjectFavicon;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issues')
                ->label('View issues')
                ->icon(Heroicon::OutlinedBugAnt)
                ->color('gray')
                ->url(fn (Project $record): string => IssueResource::urlForProject($record)),
            Action::make('rotateKey')
                ->label('Rotate key')
                ->icon(Heroicon::OutlinedKey)
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('Apps using the current DSN will stop reporting until they are given the new one.')
                ->action(function (Project $record): void {
                    $record->rotatePublicKey();

                    Notification::make()->title('Key rotated')->success()->send();
                }),
            Action::make('refreshFavicon')
                ->label('Refresh favicon')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (Project $record): bool => $record->domains() !== [])
                ->action(function (Project $record): void {
                    FetchProjectFavicon::dispatch($record->id);

                    Notification::make()->title('Fetching the favicon')->body('It appears in the project dropdown once it has been fetched.')->success()->send();
                }),
            EditAction::make()->label('Edit project'),
        ];
    }
}
