<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Filament\RecordSelectionToggle;
use App\Filament\Resources\Issues\IssueResource;
use App\Filament\Resources\Projects\Schemas\ProjectForm;
use App\Models\Project;
use App\Support\ProjectLookup;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return RecordSelectionToggle::configure($table)
            ->columns([
                TextColumn::make('name')
                    // Matches name, slug, repository, or a pasted DSN or key.
                    ->searchable(query: fn (Builder $query, string $search): Builder => app(ProjectLookup::class)->filter($query, $search))
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (Project $record): string => $record->slug),
                TextColumn::make('platform')
                    ->formatStateUsing(fn (string $state): string => ProjectForm::PLATFORMS[$state] ?? $state)
                    ->badge()
                    ->color('gray'),
                TextColumn::make('repository')
                    ->label('Git repository')
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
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
            ->recordUrl(fn (Project $record): string => IssueResource::urlForProject($record))
            ->recordAction(null)
            ->actionsColumnLabel('Actions')
            ->recordActions([
                ActionGroup::make([
                    Action::make('issues')
                        ->label('View issues')
                        ->icon(Heroicon::OutlinedBugAnt)
                        ->url(fn (Project $record): string => IssueResource::urlForProject($record)),
                    ViewAction::make()->label('View project'),
                    EditAction::make()->label('Edit project'),
                ])
                    ->label('Actions')
                    ->button()
                    ->color('gray'),
            ])
            ->toolbarActions([
                RecordSelectionToggle::action(),
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->modalDescription('This also deletes all of the selected projects\' issues and events. This cannot be undone.'),
                ]),
            ]);
    }
}
