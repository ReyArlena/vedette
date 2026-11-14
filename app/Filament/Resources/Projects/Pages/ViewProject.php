<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Issues\IssueResource;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Filament\Resources\Pages\ViewRecord;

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
                ->url(fn (Project $record): string => IssueResource::getUrl('index', [
                    'filters' => ['project_id' => ['value' => $record->id]],
                ])),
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
            EditAction::make()->label('Edit project'),
        ];
    }
}
