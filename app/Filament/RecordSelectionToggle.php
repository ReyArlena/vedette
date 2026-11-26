<?php

namespace App\Filament;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Keeps a table's bulk selection checkboxes hidden until a Select button in
 * its toolbar is pressed. The table's Livewire component needs a
 * "public bool $isSelectingRecords = false" property to hold the state.
 */
class RecordSelectionToggle
{
    /**
     * Show the checkboxes only while selecting.
     */
    public static function configure(Table $table): Table
    {
        return $table->selectable(fn (HasTable $livewire): bool => $livewire->isSelectingRecords);
    }

    /**
     * The toolbar button: "Select" shows the checkboxes, "Done" hides them
     * and clears the selection.
     */
    public static function action(): Action
    {
        return Action::make('toggleRecordSelection')
            ->label(fn (HasTable $livewire): string => $livewire->isSelectingRecords ? 'Done' : 'Select')
            ->icon(fn (HasTable $livewire): Heroicon => $livewire->isSelectingRecords ? Heroicon::OutlinedCheck : Heroicon::OutlinedListBullet)
            ->button()
            ->outlined()
            ->color(fn (HasTable $livewire): string => $livewire->isSelectingRecords ? 'primary' : 'gray')
            ->action(function (HasTable $livewire): void {
                $livewire->isSelectingRecords = ! $livewire->isSelectingRecords;

                if (! $livewire->isSelectingRecords) {
                    $livewire->deselectAllTableRecords();
                }
            });
    }
}
