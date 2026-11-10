<?php

use App\Models\Event;
use App\Models\Issue;

test('events past retention are deleted and empty issues removed', function () {
    $staleIssue = Issue::factory()->create(['last_seen' => now()->subDays(40)]);
    $staleEvent = Event::factory()->for($staleIssue)->create(['received_at' => now()->subDays(40)]);

    $activeIssue = Issue::factory()->create(['last_seen' => now()]);
    $oldEvent = Event::factory()->for($activeIssue)->create(['received_at' => now()->subDays(40)]);
    $freshEvent = Event::factory()->for($activeIssue)->create(['received_at' => now()]);

    $this->artisan('vedette:prune', ['--days' => 30, '--chunk' => 1])->assertSuccessful();

    expect(Event::query()->pluck('id')->all())->toBe([$freshEvent->id])
        ->and(Issue::query()->pluck('id')->all())->toBe([$activeIssue->id]);
});

test('retention must be at least a day', function () {
    $this->artisan('vedette:prune', ['--days' => 0])->assertFailed();
});
