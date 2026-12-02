<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Issue;
use App\Support\EventDetailLimiter;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('vedette:prune {--days= : Keep this many days of events (defaults to the Settings page value)} {--chunk=5000 : Rows deleted per query}')]
#[Description('Delete events past the retention window and issues left without events, and empty the details of events past the per issue limit')]
class PruneEventsCommand extends Command
{
    public function handle(Settings $settings, EventDetailLimiter $details): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $days = $this->option('days') === null ? $settings->retentionDays() : (int) $this->option('days');

        if ($this->option('days') !== null && $days < 1) {
            $this->components->error('Retention must be at least one day.');

            return self::FAILURE;
        }

        if (($keep = $settings->eventDetailsPerIssue()) > 0) {
            $emptied = $details->trimAll($chunk);

            $this->components->info("Emptied the details of {$emptied} event(s) past the latest {$keep} of their issue.");
        }

        if ($days === 0) {
            $this->components->info('Retention is off, events are kept forever. Nothing pruned.');

            return self::SUCCESS;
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
