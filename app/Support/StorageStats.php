<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * What the database is using, for the Settings page. Sizes are the
 * database's own estimates, and everything is cached briefly because
 * counting events reads the whole table.
 */
class StorageStats
{
    protected const CACHE_SECONDS = 60;

    /**
     * @return array{database_bytes: int|null, events_table_bytes: int|null, events: int, events_with_details: int}
     */
    public function summary(): array
    {
        return Cache::remember('vedette:storage-stats', self::CACHE_SECONDS, function (): array {
            $tables = collect(Schema::getTables(Schema::getCurrentSchemaName()));
            $eventsTable = $tables->firstWhere('name', (new Event)->getTable());

            return [
                // Not every database reports sizes; SQLite only does when
                // it is built with dbstat.
                'database_bytes' => $tables->contains(fn (array $table): bool => $table['size'] !== null) ? (int) $tables->sum('size') : null,
                'events_table_bytes' => isset($eventsTable['size']) ? (int) $eventsTable['size'] : null,
                'events' => Event::query()->count(),
                'events_with_details' => Event::query()->whereNotNull('payload')->count(),
            ];
        });
    }
}
