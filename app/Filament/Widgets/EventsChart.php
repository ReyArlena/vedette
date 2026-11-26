<?php

namespace App\Filament\Widgets;

use App\Models\Project;
use App\Support\EventStats;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/**
 * Events over time, one line per project.
 *
 * Colours come from a fixed eight-slot categorical palette (validated for
 * colour-blind separation on the dark panel surface) and follow the project,
 * not its rank: a project keeps its colour whichever range is selected. Past
 * seven projects in a range, the quieter ones fold into one "Other" line.
 */
class EventsChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Events';

    protected ?string $pollingInterval = '60s';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 'full';

    public ?string $filter = '30d';

    /**
     * Categorical palette in fixed slot order: Catppuccin Mocha blue, peach,
     * teal, yellow, pink, green, mauve and red.
     *
     * @var list<string>
     */
    public const PALETTE = ['#89b4fa', '#fab387', '#94e2d5', '#f9e2af', '#f5c2e7', '#a6e3a1', '#cba6f7', '#f38ba8'];

    /**
     * Catppuccin Mocha neutrals for the chart furniture.
     */
    public const GRID_COLOR = '#313244';

    public const TICK_COLOR = '#9399b2';

    public const LABEL_COLOR = '#cdd6f4';

    protected const OTHER_COLOR = '#7f849c';

    protected const MAX_PROJECT_LINES = 7;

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
        return $this->filter === '24h' ? 'Per hour, by project' : 'Per day, by project';
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        [$unit, $buckets] = match ($this->filter) {
            '7d' => ['day', 7],
            '30d' => ['day', 30],
            default => ['hour', 24],
        };

        $series = app(EventStats::class)->series($unit, $buckets);
        $counts = $series['counts'];

        $projects = Project::query()->whereKey(array_keys($counts))->orderBy('id')->get(['id', 'name']);

        // Up to eight projects each get a line; beyond that, the seven busiest
        // keep theirs and the rest fold into "Other".
        $shown = $projects->count() <= count(self::PALETTE)
            ? $projects
            : $projects->sortByDesc(fn (Project $project): int => array_sum($counts[$project->id]))
                ->take(self::MAX_PROJECT_LINES)
                ->sortBy('id')
                ->values();

        $slots = $this->colorSlots($shown->pluck('id')->all());

        $datasets = $shown->map(fn (Project $project): array => $this->dataset(
            $project->name,
            $counts[$project->id],
            self::PALETTE[$slots[$project->id]],
        ))->values()->all();

        $other = $projects->whereNotIn('id', $shown->pluck('id'));

        if ($other->isNotEmpty()) {
            $otherCounts = array_fill(0, $buckets, 0);

            foreach ($other as $project) {
                foreach ($counts[$project->id] as $index => $count) {
                    $otherCounts[$index] += $count;
                }
            }

            $datasets[] = $this->dataset('Other', $otherCounts, self::OTHER_COLOR);
        }

        if ($datasets === []) {
            $datasets[] = $this->dataset('Events', array_fill(0, $buckets, 0), self::PALETTE[0]);
        }

        return [
            'datasets' => $datasets,
            'labels' => array_map(
                fn (CarbonImmutable $bucket): string => $unit === 'hour' ? $bucket->format('H:00') : $bucket->format('D j M'),
                $series['buckets'],
            ),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => [
                // One line needs no legend: the heading names it.
                'legend' => [
                    'display' => count($this->getCachedData()['datasets'] ?? []) > 1,
                    'position' => 'bottom',
                    // Show each project as a line in its solid colour, not the faint fill.
                    'labels' => ['usePointStyle' => true, 'pointStyle' => 'line', 'pointStyleWidth' => 22],
                ],
                'tooltip' => ['mode' => 'index', 'intersect' => false],
            ],
            'scales' => [
                'x' => ['grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 8, 'color' => self::TICK_COLOR]],
                'y' => [
                    'beginAtZero' => true,
                    'grid' => ['color' => self::GRID_COLOR],
                    'border' => ['display' => false],
                    'ticks' => ['precision' => 0, 'color' => self::TICK_COLOR],
                ],
            ],
        ];
    }

    /**
     * Colour slot per project, in id order so it never depends on volume.
     * With up to eight projects in total, each keeps its slot whichever range
     * is selected; with more, slots follow id order among the lines shown.
     *
     * @param  list<int>  $shownIds
     * @return array<int, int>
     */
    protected function colorSlots(array $shownIds): array
    {
        $allIds = Project::query()->orderBy('id')->limit(count(self::PALETTE) + 1)->pluck('id')->all();

        return array_flip(count($allIds) <= count(self::PALETTE) ? $allIds : $shownIds);
    }

    /**
     * @param  list<int>  $data
     * @return array<string, mixed>
     */
    protected function dataset(string $label, array $data, string $color): array
    {
        return [
            'label' => $label,
            'data' => $data,
            'borderColor' => $color,
            // Same look as the small trend lines in the stats above: a soft
            // curve with a faint wash of the line colour underneath. "monotone"
            // eases in and out of flat stretches and never dips below zero,
            // which the default curve does at this size.
            'backgroundColor' => $this->translucent($color, 0.1),
            'fill' => 'start',
            'cubicInterpolationMode' => 'monotone',
            'borderWidth' => 2,
            'pointRadius' => 0,
            'pointHoverRadius' => 4,
            'pointHitRadius' => 12,
            'pointBackgroundColor' => $color,
            'pointHoverBackgroundColor' => $color,
        ];
    }

    /**
     * "#89b4fa" at the given opacity, as an rgba() colour.
     */
    protected function translucent(string $hex, float $opacity): string
    {
        [$red, $green, $blue] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));

        return "rgba({$red}, {$green}, {$blue}, {$opacity})";
    }
}
