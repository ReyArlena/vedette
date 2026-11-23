<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('View project'),
            DeleteAction::make()
                ->label('Delete project')
                ->modalDescription('This also deletes all of the project\'s issues and events, and apps using its DSN will stop reporting. This cannot be undone.'),
        ];
    }
}
