<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    /**
     * Whether the bulk selection checkboxes are showing, see RecordSelectionToggle.
     */
    public bool $isSelectingRecords = false;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
