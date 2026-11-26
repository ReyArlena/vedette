<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Issues\IssueResource;
use App\Models\Event;
use App\Models\Issue;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * The issues with the most events in the last 24 hours.
 */
class TopIssues extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Busiest issues, last 24 hours';

    protected const LIMIT = 10;

    public function table(Table $table): Table
    {
        // Count recent events once per issue in a subquery (received_at
        // index) instead of a correlated count per issue row.
        $recentEvents = Event::query()
            ->toBase()
            ->select('issue_id')
            ->selectRaw('count(*) as recent_events')
            ->where('received_at', '>=', now()->subDay()->startOfMinute())
            ->groupBy('issue_id');

        return $table
            ->query(
                Issue::query()
                    ->joinSub($recentEvents, 'recent', 'recent.issue_id', '=', 'issues.id')
                    ->select('issues.*', 'recent.recent_events')
                    ->with('project:id,name')
                    ->orderByDesc('recent.recent_events')
                    ->orderByDesc('issues.last_seen')
                    ->limit(self::LIMIT)
            )
            ->paginated(false)
            ->poll('60s')
            ->emptyStateHeading('No events in the last 24 hours')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->recordUrl(null)
            ->recordAction(null)
            ->actionsColumnLabel('Actions')
            ->recordActions([
                ActionGroup::make([
                    Action::make('view')
                        ->label('View issue')
                        ->icon(Heroicon::OutlinedEye)
                        ->url(fn (Issue $record): string => IssueResource::getUrl('view', ['record' => $record])),
                ])
                    ->label('Actions')
                    ->hiddenLabel()
                    ->button()
                    ->color('gray'),
            ])
            ->columns([
                TextColumn::make('level')->badge(),
                TextColumn::make('title')
                    ->weight('medium')
                    ->wrap()
                    ->limit(120)
                    ->description(fn (Issue $record): ?string => $record->culprit),
                TextColumn::make('project.name')->label('Project'),
                TextColumn::make('recent_events')
                    ->label('Events (24h)')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('last_seen')
                    ->label('Last seen')
                    ->since()
                    ->dateTimeTooltip(),
                TextColumn::make('status')->badge(),
            ]);
    }
}
