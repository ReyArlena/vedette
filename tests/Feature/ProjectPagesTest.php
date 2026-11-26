<?php

use App\Filament\Resources\Issues\IssueResource;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Jobs\FetchProjectFavicon;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('projects are listed with their unresolved issue counts', function () {
    $project = Project::factory()->create();
    Issue::factory()->count(2)->for($project)->create();
    Issue::factory()->resolved()->for($project)->create();

    Livewire::test(ListProjects::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$project])
        ->assertTableColumnStateSet('unresolved_issues_count', 2, $project);
});

test('lists show 100 rows a page', function () {
    Project::factory()->count(101)->create();

    $records = Livewire::test(ListProjects::class)->loadTable()->instance()->getTableRecords();

    expect($records->count())->toBe(100)
        ->and($records->total())->toBe(101);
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

test('a global search result opens that project\'s issues', function () {
    $project = Project::factory()->create(['name' => 'Checkout']);

    $result = Filament::getGlobalSearchProvider()->getResults('Checkout')->getCategories()['projects'][0];

    expect($result->url)->toBe(IssueResource::urlForProject($project));
});

test('global search finds projects only', function () {
    Issue::factory()->create(['title' => 'Checkout failed']);
    User::factory()->create(['name' => 'Checkout Charlie']);
    Project::factory()->create(['name' => 'Checkout']);

    $categories = array_keys(
        Filament::getGlobalSearchProvider()->getResults('Checkout')->getCategories()->all()
    );

    expect($categories)->toBe(['projects']);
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

test('a project can store several domains', function () {
    Queue::fake([FetchProjectFavicon::class]);

    Livewire::test(CreateProject::class)
        ->fillForm([
            'name' => 'Storefront',
            'platform' => 'php',
            'domains' => ['Shop.Example.com', 'https://www.example.com/', 'shop.example.com'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Project::query()->sole()->domains)->toBe(['shop.example.com', 'https://www.example.com']);
});

test('domains are optional', function () {
    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'Storefront', 'platform' => 'php'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Project::query()->sole()->domains)->toBeNull();
});

test('a domain must be a host or a url', function () {
    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'Storefront', 'platform' => 'php', 'domains' => ['not a domain']])
        ->call('create')
        ->assertHasFormErrors(['domains.0']);
});

test('the git repository can be left blank', function () {
    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'Storefront', 'platform' => 'php', 'repository' => ''])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Project::query()->sole()->repository)->toBeNull();
});

test('project names must be unique', function () {
    Project::factory()->create(['name' => 'Storefront']);

    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'Storefront', 'platform' => 'php'])
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);
});

test('a project can be saved with its own name unchanged', function () {
    $project = Project::factory()->create(['name' => 'Storefront']);

    Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
        ->fillForm(['repository' => 'owner/storefront'])
        ->call('save')
        ->assertHasNoFormErrors();
});

test('the database rejects duplicate project names', function () {
    Project::factory()->create(['name' => 'Storefront']);

    Project::factory()->create(['name' => 'Storefront', 'slug' => 'other']);
})->throws(UniqueConstraintViolationException::class);

test('the projects table and global search match a pasted dsn', function () {
    $project = Project::factory()->create(['name' => 'Storefront']);
    Project::factory()->create(['name' => 'Backoffice']);

    Livewire::test(ListProjects::class)
        ->loadTable()
        ->searchTable($project->dsn())
        ->assertCanSeeTableRecords([$project])
        ->assertCountTableRecords(1);

    $results = Filament::getGlobalSearchProvider()->getResults($project->public_key)->getCategories()->all();

    expect($results['projects'])->toHaveCount(1)
        ->and((string) $results['projects'][0]->title->toHtml())->toContain('Storefront');
});
