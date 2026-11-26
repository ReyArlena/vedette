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

        // Today runs from midnight, so the count starts again each day.
        $today = now()->startOfDay();
        $eventsToday = $stats->countSince($today);
        $eventsYesterday = $stats->countSince($today->copy()->subDay(), $today);

        // One point per hour of today so far (at least two, so there is a line).
        $hourly = $stats->totals('hour', 24);
        $todayByHour = array_slice($hourly, -max(2, now()->hour + 1));

        $newIssuesPerDay = $stats->newIssuesPerDay(7);

        $unresolved = Issue::query()->unresolved()->count();

        return [
            Stat::make('Unresolved issues', number_format($unresolved))
                ->description('Open issues across all projects')
                ->descriptionIcon(Heroicon::OutlinedBugAnt)
                ->color($unresolved > 0 ? 'danger' : 'success')
                ->url(IssueResource::getUrl('index')),
            Stat::make('Events today', number_format($eventsToday))
                ->description($eventsYesterday === 0 ? 'None yesterday' : number_format($eventsYesterday).' yesterday')
                ->descriptionIcon($eventsToday > $eventsYesterday ? Heroicon::OutlinedArrowTrendingUp : null)
                ->chart($todayByHour)
                ->color('primary'),
            Stat::make('New issues, last 7 days', number_format(array_sum($newIssuesPerDay)))
                ->description(number_format(end($newIssuesPerDay)).' today')
                ->chart($newIssuesPerDay)
                ->color('warning'),
        ];
    }
}
