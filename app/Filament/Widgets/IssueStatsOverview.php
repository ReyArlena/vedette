<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Issues\IssueResource;
use App\Models\Issue;
use App\Support\EventStats;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Headline numbers for the dashboard, each with a small trend line.
 */
class IssueStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $stats = app(EventStats::class);

        $eventsLast24h = $stats->countSince(now()->subDay());
        $eventsPrevious24h = $stats->countSince(now()->subDays(2), now()->subDay());

        $newIssuesPerDay = $stats->newIssuesPerDay(7);

        $unresolved = Issue::query()->unresolved()->count();

        return [
            Stat::make('Unresolved issues', number_format($unresolved))
                ->description('Open issues across all projects')
                ->descriptionIcon(Heroicon::OutlinedBugAnt)
                ->color($unresolved > 0 ? 'danger' : 'success')
                ->url(IssueResource::getUrl('index')),
            Stat::make('Events, last 24 hours', number_format($eventsLast24h))
                ->description($this->changeDescription($eventsLast24h, $eventsPrevious24h))
                ->descriptionIcon($eventsLast24h > $eventsPrevious24h ? Heroicon::OutlinedArrowTrendingUp : Heroicon::OutlinedArrowTrendingDown)
                ->chart($stats->totals('hour', 24))
                ->color('primary'),
            Stat::make('New issues, last 7 days', number_format(array_sum($newIssuesPerDay)))
                ->description(number_format(end($newIssuesPerDay)).' today')
                ->chart($newIssuesPerDay)
                ->color('warning'),
        ];
    }

    protected function changeDescription(int $current, int $previous): string
    {
        if ($previous === 0) {
            return $current === 0 ? 'No events in the previous 24 hours either' : 'None in the previous 24 hours';
        }

        $change = (int) round(($current - $previous) / $previous * 100);

        return ($change >= 0 ? '+' : '').$change.'% on the previous 24 hours';
    }
}
