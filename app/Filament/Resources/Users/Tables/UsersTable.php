<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\RecordSelectionToggle;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return RecordSelectionToggle::configure($table)
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (User $record): ?string => $record->is(auth()->user()) ? 'You' : null),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                ToggleColumn::make('receives_alerts')
                    ->label('Email alerts'),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->defaultSort('name')
            // Nobody can select (and so bulk delete) their own account.
            ->checkIfRecordIsSelectableUsing(fn (User $record): bool => ! $record->is(auth()->user()))
            ->recordUrl(null)
            ->recordAction(null)
            ->actionsColumnLabel('Actions')
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->label('Edit user'),
                ])
                    ->label('Actions')
                    ->button()
                    ->color('gray'),
            ])
            ->toolbarActions([
                RecordSelectionToggle::action(),
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
