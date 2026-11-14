<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Issue;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Event counts bucketed by hour or day for the dashboard.
 *
 * Counting happens in the database (one GROUP BY on the received_at index),
 * never by loading events, and results are cached briefly so a dashboard
 * full of widgets costs a handful of queries per minute at most.
 */
class EventStats
{
    protected const CACHE_SECONDS = 60;

    /**
     * Event counts per bucket and project, with empty buckets filled in.
     *
     * @param  'hour'|'day'  $unit
     * @return array{buckets: list<CarbonImmutable>, counts: array<int, list<int>>}
     */
    public function series(string $unit, int $buckets): array
    {
        $end = CarbonImmutable::now()->startOf($unit);
        $start = $end->sub($unit, $buckets - 1);

        $rows = Cache::remember(
            "vedette:event-stats:{$unit}:{$buckets}:{$end->getTimestamp()}",
            self::CACHE_SECONDS,
            fn (): array => Event::query()
                ->toBase()
                ->selectRaw($this->bucketExpression('received_at', $unit).' as bucket, project_id, count(*) as aggregate')
                ->where('received_at', '>=', $start)
                ->groupBy('bucket', 'project_id')
                ->get()
                ->map(fn (object $row): array => [
                    'bucket' => (string) $row->bucket,
                    'project_id' => (int) $row->project_id,
                    'aggregate' => (int) $row->aggregate,
                ])
                ->all(),
        );

        $keys = [];
        $labels = [];

        for ($i = 0; $i < $buckets; $i++) {
            $bucket = $start->add($unit, $i);
            $keys[$bucket->format($this->phpFormat($unit))] = $i;
            $labels[] = $bucket;
        }

        $counts = [];

        foreach ($rows as $row) {
            if (! isset($keys[$row['bucket']])) {
                continue;
            }

            $counts[$row['project_id']] ??= array_fill(0, $buckets, 0);
            $counts[$row['project_id']][$keys[$row['bucket']]] += $row['aggregate'];
        }

        return ['buckets' => $labels, 'counts' => $counts];
    }

    /**
     * Total events per bucket across all projects.
     *
     * @param  'hour'|'day'  $unit
     * @return list<int>
     */
    public function totals(string $unit, int $buckets): array
    {
        $totals = array_fill(0, $buckets, 0);

        foreach ($this->series($unit, $buckets)['counts'] as $projectCounts) {
            foreach ($projectCounts as $index => $count) {
                $totals[$index] += $count;
            }
        }

        return $totals;
    }

    public function countSince(CarbonInterface $since, ?CarbonInterface $until = null): int
    {
        // Minute precision so the cache key is shared between requests.
        $since = CarbonImmutable::instance($since)->startOfMinute();
        $until = $until === null ? null : CarbonImmutable::instance($until)->startOfMinute();

        return Cache::remember(
            "vedette:event-count:{$since->getTimestamp()}:".($until?->getTimestamp() ?? 'now'),
            self::CACHE_SECONDS,
            fn (): int => Event::query()
                ->where('received_at', '>=', $since)
                ->when($until, fn ($query) => $query->where('received_at', '<', $until))
                ->count(),
        );
    }

    /**
     * The projects with the most events since a time, busiest first.
     *
     * @return array<int, int> project id => event count
     */
    public function topProjects(CarbonInterface $since, int $limit): array
    {
        $since = CarbonImmutable::instance($since)->startOfMinute();

        return Cache::remember(
            "vedette:top-projects:{$since->getTimestamp()}:{$limit}",
            self::CACHE_SECONDS,
            fn (): array => Event::query()
                ->toBase()
                ->select('project_id')
                ->selectRaw('count(*) as aggregate')
                ->where('received_at', '>=', $since)
                ->groupBy('project_id')
                ->orderByDesc('aggregate')
                ->limit($limit)
                ->pluck('aggregate', 'project_id')
                ->map(fn (mixed $count): int => (int) $count)
                ->all(),
        );
    }

    /**
     * New issues per day (by first seen) for the last $days days.
     *
     * @return list<int>
     */
    public function newIssuesPerDay(int $days): array
    {
        $end = CarbonImmutable::now()->startOfDay();
        $start = $end->subDays($days - 1);

        $rows = Cache::remember(
            "vedette:new-issue-stats:{$days}:{$end->getTimestamp()}",
            self::CACHE_SECONDS,
            fn (): array => Issue::query()
                ->toBase()
                ->selectRaw($this->bucketExpression('first_seen', 'day').' as bucket, count(*) as aggregate')
                ->where('first_seen', '>=', $start)
                ->groupBy('bucket')
                ->pluck('aggregate', 'bucket')
                ->all(),
        );

        $counts = [];

        for ($i = 0; $i < $days; $i++) {
            $counts[] = (int) ($rows[$start->addDays($i)->format('Y-m-d')] ?? 0);
        }

        return $counts;
    }

    /**
     * SQL that truncates a datetime column to the bucket, matching phpFormat().
     * The column name is always a literal from this class, never user input.
     */
    protected function bucketExpression(string $column, string $unit): string
    {
        $driver = DB::connection()->getDriverName();

        return match ($driver) {
            'sqlite' => $unit === 'hour' ? "strftime('%Y-%m-%d %H', {$column})" : "strftime('%Y-%m-%d', {$column})",
            'pgsql' => $unit === 'hour' ? "to_char({$column}, 'YYYY-MM-DD HH24')" : "to_char({$column}, 'YYYY-MM-DD')",
            default => $unit === 'hour' ? "DATE_FORMAT({$column}, '%Y-%m-%d %H')" : "DATE_FORMAT({$column}, '%Y-%m-%d')",
        };
    }

    protected function phpFormat(string $unit): string
    {
        return $unit === 'hour' ? 'Y-m-d H' : 'Y-m-d';
    }
}
