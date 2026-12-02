<?php

use App\Jobs\OptimizeEventsTable;
use App\Jobs\PruneEvents;
use App\Models\Event;
use App\Models\Issue;
use App\Support\EventPruner;
use App\Support\Settings;
use Illuminate\Support\Facades\Queue;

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

test('the background job deletes everything past retention, handing over when its time is up', function () {
    app(Settings::class)->setMany(['retention.days' => 30]);

    $staleIssue = Issue::factory()->create(['last_seen' => now()->subDays(40)]);
    Event::factory()->for($staleIssue)->count(3)->create(['received_at' => now()->subDays(40)]);
    $activeIssue = Issue::factory()->create(['last_seen' => now()]);
    $freshEvent = Event::factory()->for($activeIssue)->create(['received_at' => now()]);

    // No time allowance and one row per query, so each job does one step and queues the next.
    PruneEvents::dispatch(seconds: 0, chunk: 1);

    expect(Event::query()->pluck('id')->all())->toBe([$freshEvent->id])
        ->and(Issue::query()->pluck('id')->all())->toBe([$activeIssue->id]);
});

test('a prune job that runs out of time queues the rest of the work', function () {
    Queue::fake();
    app(Settings::class)->setMany(['retention.days' => 30]);
    Event::factory()->count(3)->create(['received_at' => now()->subDays(40)]);

    (new PruneEvents(seconds: 0, chunk: 1))->handle(app(Settings::class), app(EventPruner::class));

    Queue::assertPushed(PruneEvents::class, fn (PruneEvents $job): bool => $job->deleted === 1 && $job->chunk === 1);
    Queue::assertNotPushed(OptimizeEventsTable::class);
    expect(Event::query()->count())->toBe(2);
});

test('the events table is rebuilt once pruning is done, but only when events were deleted', function (int $deletedBefore, int $staleEvents, bool $rebuilt) {
    Queue::fake();
    app(Settings::class)->setMany(['retention.days' => 30]);
    Event::factory()->count($staleEvents)->create(['received_at' => now()->subDays(40)]);
    Event::factory()->create(['received_at' => now()]);

    (new PruneEvents(deleted: $deletedBefore))->handle(app(Settings::class), app(EventPruner::class));

    Queue::assertNotPushed(PruneEvents::class);
    Queue::assertPushed(OptimizeEventsTable::class, $rebuilt ? 1 : 0);
    expect(Event::query()->count())->toBe(1);
})->with([
    'deleted by this job' => [0, 2, true],
    'deleted by an earlier job' => [5, 0, true],
    'nothing deleted' => [0, 0, false],
]);

test('the background job deletes nothing while retention is off', function () {
    Queue::fake();
    Event::factory()->create(['received_at' => now()->subDays(400)]);

    (new PruneEvents)->handle(app(Settings::class), app(EventPruner::class));

    Queue::assertNothingPushed();
    expect(Event::query()->count())->toBe(1);
});
