<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Issue;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('vedette:prune {--days= : Keep this many days of events (defaults to vedette.retention_days)} {--chunk=5000 : Rows deleted per query}')]
#[Description('Delete events past the retention window and issues left without events')]
class PruneEventsCommand extends Command
{
    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('vedette.retention_days'));
        $chunk = max(1, (int) $this->option('chunk'));

        if ($days < 1) {
            $this->components->error('Retention must be at least one day.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);

        // Delete in bounded batches by id so no single query locks a large
        // part of the events table.
        $events = 0;

        do {
            $ids = Event::query()
                ->where('received_at', '<', $cutoff)
                ->orderBy('id')
                ->limit($chunk)
                ->pluck('id');

            $events += $ids->isEmpty() ? 0 : Event::query()->whereKey($ids)->delete();
        } while ($ids->count() === $chunk);

        $issues = Issue::query()
            ->where('last_seen', '<', $cutoff)
            ->whereDoesntHave('events')
            ->delete();

        $this->components->info("Pruned {$events} event(s) and {$issues} issue(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
