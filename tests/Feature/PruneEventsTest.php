<?php

use App\Models\Event;
use App\Models\Issue;
use App\Support\Settings;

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

test('nothing is pruned while retention is off', function () {
    $issue = Issue::factory()->create(['last_seen' => now()->subDays(400)]);
    $event = Event::factory()->for($issue)->create(['received_at' => now()->subDays(400)]);

    $this->artisan('vedette:prune')->assertSuccessful();

    expect(Event::query()->pluck('id')->all())->toBe([$event->id])
        ->and(Issue::query()->pluck('id')->all())->toBe([$issue->id]);
});

test('the retention period from the settings page is used when no days are given', function () {
    app(Settings::class)->setMany(['retention.days' => 30]);

    $issue = Issue::factory()->create(['last_seen' => now()]);
    Event::factory()->for($issue)->create(['received_at' => now()->subDays(40)]);
    $freshEvent = Event::factory()->for($issue)->create(['received_at' => now()->subDays(20)]);

    $this->artisan('vedette:prune')->assertSuccessful();

    expect(Event::query()->pluck('id')->all())->toBe([$freshEvent->id]);
});
