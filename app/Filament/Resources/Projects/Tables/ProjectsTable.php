<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Filament\Resources\Issues\IssueResource;
use App\Filament\Resources\Projects\Schemas\ProjectForm;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (Project $record): string => $record->slug),
                TextColumn::make('platform')
                    ->formatStateUsing(fn (string $state): string => ProjectForm::PLATFORMS[$state] ?? $state)
                    ->badge()
                    ->color('gray'),
                TextColumn::make('unresolved_issues_count')
                    ->label('Unresolved')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'success'),
                TextColumn::make('issues_max_last_seen')
                    ->label('Last event')
                    ->since()
                    ->sortable()
                    ->placeholder('Never'),
            ])
            ->defaultSort('name')
            ->recordActions([
                Action::make('issues')
                    ->icon(Heroicon::OutlinedBugAnt)
                    ->color('gray')
                    ->url(fn (Project $record): string => IssueResource::getUrl('index', [
                        'filters' => ['project_id' => ['value' => $record->id]],
                    ])),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
