<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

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
