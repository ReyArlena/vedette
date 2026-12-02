<?php

use App\Filament\Resources\Issues\Pages\ViewIssue;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Support\Settings;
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

test('the issue page steps back no further than the events that keep their details', function () {
    $this->actingAs(User::factory()->create());
    app(Settings::class)->setMany(['retention.event_details_per_issue' => 2]);

    $issue = Issue::factory()->create(['times_seen' => 3]);
    $emptied = Event::factory()->for($issue)->create(['received_at' => now()->subMinutes(2), 'payload' => null]);
    $older = Event::factory()->for($issue)->create(['received_at' => now()->subMinute()]);
    $newest = Event::factory()->for($issue)->create(['received_at' => now()]);

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])
        ->assertSee('Event 1 of 3')
        ->assertSee('stack traces retained for the 2 most recent')
        ->assertSet('eventNavigation.older', $older->id)
        ->assertSet('eventNavigation.oldest', $older->id)
        ->call('showEvent', $older->id)
        ->assertSet('eventNavigation.older', null)
        ->assertSet('eventNavigation.newer', $newest->id)
        ->call('showEvent', $emptied->id)
        ->assertSee('The stack trace of this event is no longer stored')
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
