<?php

namespace App\Filament\Widgets;

use App\Models\Project;
use App\Support\EventStats;
use Filament\Widgets\ChartWidget;

/**
 * The projects with the most events, as horizontal bars.
 *
 * One measure across categories, so every bar is the same colour and the
 * project name on the axis carries identity; no legend needed.
 */
class TopProjectsChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Top projects';

    protected ?string $pollingInterval = '60s';

    protected int|string|array $columnSpan = 'full';

    public ?string $filter = '24h';

    public const LIMIT = 10;

    protected function getFilters(): ?array
    {
        return [
            '24h' => 'Last 24 hours',
            '7d' => 'Last 7 days',
            '30d' => 'Last 30 days',
        ];
    }

    public function getDescription(): ?string
    {
        return 'Projects with the most events (top '.self::LIMIT.')';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $since = match ($this->filter) {
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => now()->subDay(),
        };

        $counts = app(EventStats::class)->topProjects($since, self::LIMIT);
        $names = Project::query()->whereKey(array_keys($counts))->pluck('name', 'id');

        return [
            'datasets' => [[
                'label' => 'Events',
                'data' => array_values($counts),
                'backgroundColor' => EventsChart::PALETTE[0],
                'borderRadius' => 4,
                'borderSkipped' => 'start',
                'maxBarThickness' => 24,
            ]],
            'labels' => array_map(fn (int $projectId): string => $names[$projectId] ?? 'Deleted project', array_keys($counts)),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'grid' => ['color' => EventsChart::GRID_COLOR],
                    'border' => ['display' => false],
                    'ticks' => ['precision' => 0, 'color' => EventsChart::TICK_COLOR],
                ],
                'y' => ['grid' => ['display' => false], 'ticks' => ['color' => EventsChart::LABEL_COLOR]],
            ],
        ];
    }

    /**
     * Grow with the number of bars so they stay a readable thickness.
     */
    public function getMaxHeight(): ?string
    {
        return (80 + 32 * max(1, count($this->getCachedData()['labels'] ?? []))).'px';
    }
}
