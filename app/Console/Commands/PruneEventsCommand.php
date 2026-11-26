<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Issue;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('vedette:prune {--days= : Keep this many days of events (defaults to the Settings page value)} {--chunk=5000 : Rows deleted per query}')]
#[Description('Delete events past the retention window and issues left without events')]
class PruneEventsCommand extends Command
{
    public function handle(Settings $settings): int
    {
        $chunk = max(1, (int) $this->option('chunk'));

        if ($this->option('days') === null) {
            $days = $settings->retentionDays();

            if ($days === 0) {
                $this->components->info('Retention is off, events are kept forever. Nothing pruned.');

                return self::SUCCESS;
            }
        } else {
            $days = (int) $this->option('days');

            if ($days < 1) {
                $this->components->error('Retention must be at least one day.');

                return self::FAILURE;
            }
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
