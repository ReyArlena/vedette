<?php

use App\Filament\Resources\Issues\Pages\ViewIssue;
use App\Jobs\OptimizeEventsTable;
use App\Jobs\TrimEventDetails;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Support\EventDetailLimiter;
use App\Support\Settings;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

/**
 * Throw from a fixed spot so repeated calls land in one issue.
 */
function repeatedFailure(): RuntimeException
{
    try {
        throw new RuntimeException('Stock lookup failed');
    } catch (RuntimeException $exception) {
        return $exception;
    }
}

/**
 * Event ids of an issue that still have their details, oldest first.
 *
 * @return list<int>
 */
function eventsWithDetails(Issue $issue): array
{
    return $issue->events()->whereNotNull('payload')->orderBy('id')->pluck('id')->all();
}

test('only the latest events of an issue keep their details, and every event stays counted', function () {
    app(Settings::class)->setMany(['retention.event_details_per_issue' => 2]);
    $project = Project::factory()->create();

    foreach (range(1, 4) as $minute) {
        $this->travelTo(now()->addMinute());
        postEnvelope($project, sentryEnvelope($project, repeatedFailure()))->assertOk();
    }

    postEnvelope($project, sentryEnvelope($project, new LogicException('A different error')))->assertOk();

    $issue = Issue::query()->where('title', 'like', 'RuntimeException%')->sole();
    $events = $issue->events()->orderBy('id')->pluck('id')->all();

    expect($issue->times_seen)->toBe(4)
        ->and($events)->toHaveCount(4)
        ->and(eventsWithDetails($issue))->toBe(array_slice($events, 2))
        ->and(Event::query()->whereNotNull('payload')->count())->toBe(3);
});

test('every event keeps its details while the limit is off', function () {
    $project = Project::factory()->create();

    foreach (range(1, 3) as $attempt) {
        postEnvelope($project, sentryEnvelope($project, repeatedFailure()))->assertOk();
    }

    expect(Event::query()->whereNotNull('payload')->count())->toBe(3);
});

test('the daily clean up applies a lowered limit to events already stored', function () {
    $issue = Issue::factory()->create(['times_seen' => 5]);
    $events = collect(range(5, 1))->map(fn (int $minutesAgo) => Event::factory()->for($issue)->create(['received_at' => now()->subMinutes($minutesAgo)]));
    $smallIssue = Issue::factory()->create(['times_seen' => 1]);
    Event::factory()->for($smallIssue)->create();

    app(Settings::class)->setMany(['retention.event_details_per_issue' => 2]);

    $this->artisan('vedette:prune', ['--chunk' => 2])->assertSuccessful();

    expect(eventsWithDetails($issue))->toBe($events->slice(3)->pluck('id')->all())
        ->and(eventsWithDetails($smallIssue))->toHaveCount(1)
        ->and(Event::query()->count())->toBe(6);
});

test('the background job works through every issue, handing over when its time is up', function () {
    $issues = Issue::factory()->count(3)->create(['times_seen' => 3]);
    $issues->each(fn (Issue $issue) => collect(range(3, 1))->each(
        fn (int $minutesAgo) => Event::factory()->for($issue)->create(['received_at' => now()->subMinutes($minutesAgo)]),
    ));

    app(Settings::class)->setMany(['retention.event_details_per_issue' => 1]);

    // No time allowance, so each job does one step and queues the next.
    TrimEventDetails::dispatch(seconds: 0);

    $issues->each(fn (Issue $issue) => expect(eventsWithDetails($issue))->toBe([$issue->events()->latest('received_at')->value('id')]));

    expect(Event::query()->count())->toBe(9);
});

test('a job that runs out of time queues the rest of the work', function () {
    Queue::fake();
    $issues = Issue::factory()->count(2)->create(['times_seen' => 2]);
    $issues->each(fn (Issue $issue) => Event::factory()->for($issue)->count(2)->create());
    app(Settings::class)->setMany(['retention.event_details_per_issue' => 1]);

    (new TrimEventDetails(seconds: 0))->handle(app(EventDetailLimiter::class));

    Queue::assertPushed(TrimEventDetails::class, fn (TrimEventDetails $job): bool => $job->afterIssueId === $issues[0]->id && $job->emptied === 1);
    Queue::assertNotPushed(OptimizeEventsTable::class);
    expect(eventsWithDetails($issues[0]))->toHaveCount(1)
        ->and(eventsWithDetails($issues[1]))->toHaveCount(2);
});

test('the events table is rebuilt once the last job is done, but only when events were emptied', function (int $emptiedBefore, int $eventsOverTheLimit, bool $rebuilt) {
    Queue::fake();
    $issue = Issue::factory()->create(['times_seen' => 1 + $eventsOverTheLimit]);
    Event::factory()->for($issue)->count(1 + $eventsOverTheLimit)->create();
    app(Settings::class)->setMany(['retention.event_details_per_issue' => 1]);

    (new TrimEventDetails(emptied: $emptiedBefore))->handle(app(EventDetailLimiter::class));

    Queue::assertNotPushed(TrimEventDetails::class);
    Queue::assertPushed(OptimizeEventsTable::class, $rebuilt ? 1 : 0);
})->with([
    'emptied by this job' => [0, 2, true],
    'emptied by an earlier job' => [5, 0, true],
    'nothing emptied' => [0, 0, false],
]);

test('databases whose rebuild would lock the events table are left alone', function () {
    expect(app(EventDetailLimiter::class)->reclaimSpace())->toBeFalse();
});

test('the issue page steps back into events whose stack trace was cleared and says so', function () {
    $this->actingAs(User::factory()->create());
    app(Settings::class)->setMany(['retention.event_details_per_issue' => 2]);

    $issue = Issue::factory()->create(['times_seen' => 3]);
    $emptied = Event::factory()->for($issue)->create(['received_at' => now()->subMinutes(2), 'payload' => null, 'environment' => 'staging']);
    $older = Event::factory()->for($issue)->create(['received_at' => now()->subMinute()]);
    Event::factory()->for($issue)->create(['received_at' => now()]);

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])
        ->assertSee('Event 1 of 3')
        ->assertSee('stack traces retained for the 2 most recent')
        ->assertSet('eventNavigation.oldest', $emptied->id)
        ->call('showEvent', $older->id)
        ->assertDontSee('Stack trace is no longer available')
        ->assertSet('eventNavigation.older', $emptied->id)
        ->call('showEvent', $emptied->id)
        ->assertSee('Event 3 of 3')
        ->assertSee('staging')
        ->assertSee('Stack trace is no longer available and has been cleared to reduce the database footprint')
        ->assertDontSee('Raw event');
});

test('the api says when the details of an event are no longer stored', function () {
    Sanctum::actingAs(User::factory()->create(), ['read']);
    $issue = Issue::factory()->create();
    $kept = Event::factory()->for($issue)->create();
    $emptied = Event::factory()->for($issue)->create(['payload' => null]);

    $this->getJson("/api/v1/events/{$kept->id}")->assertOk()->assertJsonPath('data.details_stored', true);

    $this->getJson("/api/v1/events/{$emptied->id}?raw=1")
        ->assertOk()
        ->assertJsonPath('data.details_stored', false)
        ->assertJsonPath('data.exceptions', [])
        ->assertJsonPath('data.payload', null);
});
