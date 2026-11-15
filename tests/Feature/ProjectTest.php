<?php

use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;

test('a new project gets a public key and a slug', function () {
    $project = Project::factory()->create(['name' => 'My Shop']);

    expect($project->public_key)->toMatch('/^[0-9a-f]{32}$/')
        ->and($project->slug)->toBe('my-shop');
});

test('slugs stay unique when different names make the same slug', function () {
    Project::factory()->create(['name' => 'Shop']);

    $second = Project::factory()->create(['name' => 'Shop!']);

    expect($second->slug)->toBe('shop-2');
});

test('the dsn points at the app url with the public key and project id', function () {
    config(['app.url' => 'https://vedette.test']);

    $project = Project::factory()->create();

    expect($project->dsn())->toBe("https://{$project->public_key}@vedette.test/{$project->id}");
});

test('the dsn keeps a port and sub path from the app url', function () {
    config(['app.url' => 'http://localhost:8000/errors/']);

    $project = Project::factory()->create();

    expect($project->dsn())->toBe("http://{$project->public_key}@localhost:8000/errors/{$project->id}");
});

test('rotating the public key replaces it', function () {
    $project = Project::factory()->create();
    $oldKey = $project->public_key;

    $project->rotatePublicKey();

    expect($project->fresh()->public_key)
        ->not->toBe($oldKey)
        ->toMatch('/^[0-9a-f]{32}$/');
});

test('deleting a project removes its issues and events', function () {
    $event = Event::factory()->create();
    $project = $event->project;
    $untouched = Event::factory()->create();

    $project->delete();

    expect(Issue::query()->whereBelongsTo($project)->exists())->toBeFalse()
        ->and(Event::query()->whereKey($event->id)->exists())->toBeFalse()
        ->and(Event::query()->whereKey($untouched->id)->exists())->toBeTrue();
});
