<?php

namespace App\Filament\Resources\Issues\Tables;

use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Filament\Resources\Issues\IssueResource;
use App\Models\Issue;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;

class IssuesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Issue')
                    ->searchable(['title', 'culprit'])
                    ->weight('medium')
                    ->wrap()
                    // Titles can be one long unbroken string (a URL, a JSON blob);
                    // let those break so they cannot push the other columns away.
                    ->extraAttributes(['class' => 'wrap-anywhere'])
                    ->limit(160)
                    ->description(fn (Issue $record): View => view('filament.issues.partials.badges', [
                        'level' => $record->level,
                        'status' => $record->status,
                    ]), position: 'above')
                    ->description(fn (Issue $record): ?string => $record->culprit),
                TextColumn::make('project.name')
                    ->label('Project')
                    // Every row would say the same thing while one project is picked.
                    ->hidden(fn (HasTable $livewire): bool => filled($livewire->tableFilters['project_id']['value'] ?? null))
                    ->toggleable(),
                TextColumn::make('times_seen')
                    ->label('Events')
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('last_seen')
                    ->label('Last seen')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
                TextColumn::make('first_seen')
                    ->label('Age')
                    ->formatStateUsing(fn (CarbonInterface $state): string => $state->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE))
                    ->dateTimeTooltip()
                    ->sortable(),
                TextColumn::make('last_release')
                    ->label('Release')
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('last_seen', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(IssueStatus::class)
                    ->default(IssueStatus::Unresolved->value),
                SelectFilter::make('project_id')
                    ->label('Project')
                    ->relationship('project', 'name')
                    ->preload(),
                SelectFilter::make('level')
                    ->options(Level::class),
            ])
            // The dropdowns in the toolbar (see ListIssues) are the filter
            // controls, so Filament's own panel and pills stay out of sight.
            ->filtersLayout(FiltersLayout::Hidden)
            ->hiddenFilterIndicators()
            ->persistFiltersInSession()
            ->poll('30s')
            ->recordUrl(fn (Issue $record): string => IssueResource::getUrl('view', ['record' => $record]))
            ->recordAction(null)
            ->actionsColumnLabel('Actions')
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('View issue'),
                    Action::make('resolve')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->visible(fn (Issue $record): bool => $record->status !== IssueStatus::Resolved)
                        ->action(fn (Issue $record) => $record->resolve()),
                    Action::make('ignore')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->visible(fn (Issue $record): bool => $record->status === IssueStatus::Unresolved)
                        ->action(fn (Issue $record) => $record->ignore()),
                    Action::make('unresolve')
                        ->label(fn (?Issue $record): string => $record?->status === IssueStatus::Ignored ? 'Stop ignoring' : 'Mark unresolved')
                        ->icon(fn (?Issue $record): Heroicon => $record?->status === IssueStatus::Ignored ? Heroicon::OutlinedEye : Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (Issue $record): bool => $record->status !== IssueStatus::Unresolved)
                        ->action(fn (Issue $record) => $record->unresolve()),
                ])
                    ->label('Actions')
                    ->hiddenLabel()
                    ->button()
                    ->color('gray'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::statusBulkAction('resolve', 'Resolve', Heroicon::OutlinedCheckCircle, IssueStatus::Resolved),
                    static::statusBulkAction('ignore', 'Ignore', Heroicon::OutlinedEyeSlash, IssueStatus::Ignored),
                    static::statusBulkAction('unresolve', 'Mark unresolved', Heroicon::OutlinedArrowUturnLeft, IssueStatus::Unresolved),
                    DeleteBulkAction::make()
                        ->modalDescription('This also deletes all of the selected issues\' events. Errors that happen again come back as new issues.'),
                ]),
            ]);
    }

    /**
     * One UPDATE for the whole selection rather than a save per issue.
     */
    protected static function statusBulkAction(string $name, string $label, Heroicon $icon, IssueStatus $status): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon($icon)
            ->deselectRecordsAfterCompletion()
            ->action(fn (Collection $records) => Issue::query()
                ->whereKey($records->modelKeys())
                ->update([
                    'status' => $status,
                    'resolved_at' => $status === IssueStatus::Resolved ? now() : null,
                ]));
    }
}
