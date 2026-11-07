<?php

use App\Enums\IssueStatus;
use App\Models\Event;
use App\Models\Issue;

test('latest event is the most recently received one', function () {
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->create(['received_at' => now()->subHour()]);
    $latest = Event::factory()->for($issue)->create(['received_at' => now()]);

    $loaded = Issue::query()->with('latestEvent')->find($issue->id);

    expect($loaded->latestEvent->id)->toBe($latest->id);
});

test('events inherit the project of their issue', function () {
    $event = Event::factory()->create();

    expect($event->project_id)->toBe($event->issue->project_id);
});

test('an issue can be resolved, ignored and unresolved', function () {
    $issue = Issue::factory()->create();

    $issue->resolve();
    expect($issue->status)->toBe(IssueStatus::Resolved)
        ->and($issue->resolved_at)->not->toBeNull();

    $issue->ignore();
    expect($issue->status)->toBe(IssueStatus::Ignored)
        ->and($issue->resolved_at)->toBeNull();

    $issue->unresolve();
    expect($issue->fresh()->status)->toBe(IssueStatus::Unresolved);
});

test('the unresolved scope only returns unresolved issues', function () {
    $open = Issue::factory()->create();
    Issue::factory()->resolved()->create();
    Issue::factory()->ignored()->create();

    expect(Issue::query()->unresolved()->pluck('id')->all())->toBe([$open->id]);
});

test('deleting an issue removes its events', function () {
    $issue = Issue::factory()->create();
    Event::factory()->count(3)->for($issue)->create();
    $untouched = Event::factory()->create();

    $issue->delete();

    expect(Event::query()->where('issue_id', $issue->id)->exists())->toBeFalse()
        ->and(Event::query()->whereKey($untouched->id)->exists())->toBeTrue();
});
