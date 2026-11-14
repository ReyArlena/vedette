<?php

use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('projects are listed with their unresolved issue counts', function () {
    $project = Project::factory()->create();
    Issue::factory()->count(2)->for($project)->create();
    Issue::factory()->resolved()->for($project)->create();

    Livewire::test(ListProjects::class)
        ->assertCanSeeTableRecords([$project])
        ->assertTableColumnStateSet('unresolved_issues_count', 2, $project);
});

test('a project can be created', function () {
    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'Storefront', 'platform' => 'php'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Project::query()->sole()->slug)->toBe('storefront');
});

test('the project page shows its dsn', function () {
    $project = Project::factory()->create();

    $this->get(ProjectResource::getUrl('view', ['record' => $project]))
        ->assertOk()
        ->assertSee($project->dsn());
});

test('the project key can be rotated', function () {
    $project = Project::factory()->create();
    $oldKey = $project->public_key;

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->callAction('rotateKey');

    expect($project->fresh()->public_key)->not->toBe($oldKey);
});

test('global search lists projects before issues', function () {
    Issue::factory()->create(['title' => 'Checkout failed']);
    Project::factory()->create(['name' => 'Checkout']);

    $categories = array_keys(
        Filament::getGlobalSearchProvider()->getResults('Checkout')->getCategories()->all()
    );

    expect($categories)->toBe(['projects', 'issues']);
});

test('a project can store an optional git repository', function () {
    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'Storefront', 'platform' => 'php', 'repository' => '  owner/storefront  '])
        ->call('create')
        ->assertHasNoFormErrors();

    $project = Project::query()->sole();
    expect($project->repository)->toBe('owner/storefront');

    $this->get(ProjectResource::getUrl('view', ['record' => $project]))->assertSee('owner/storefront');
});

test('the git repository can be left blank', function () {
    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'Storefront', 'platform' => 'php', 'repository' => ''])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Project::query()->sole()->repository)->toBeNull();
});
