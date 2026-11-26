<?php

use App\Filament\Resources\Issues\IssueResource;
use App\Filament\Resources\Issues\Pages\ListIssues;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Widgets\TopIssues;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

dataset('tables', [
    'users' => [ListUsers::class, fn () => User::factory()->create()],
    'busiest issues' => [TopIssues::class, fn () => Event::factory()->create()->issue],
]);

test('rows are not clickable and actions sit in one Actions button', function (string $component, Closure $makeRecord) {
    $record = $makeRecord();
    $table = Livewire::test($component)->instance()->getTable();

    $actions = $table->getRecordActions();

    expect($table->getRecordUrl($record))->toBeNull()
        ->and($table->getRecordAction($record))->toBeNull()
        ->and($table->getActionsColumnLabel())->toBe('Actions')
        ->and($actions)->toHaveCount(1)
        ->and($actions[0])->toBeInstanceOf(ActionGroup::class)
        ->and($actions[0]->getLabel())->toBe('Actions');
})->with('tables');

test('clicking an issue row opens the issue and its actions sit in one Actions button', function () {
    $issue = Issue::factory()->create();
    $table = Livewire::test(ListIssues::class)->instance()->getTable();

    $actions = $table->getRecordActions();

    expect($table->getRecordUrl($issue))->toBe(route('filament.admin.resources.issues.view', $issue))
        ->and($table->getRecordAction($issue))->toBeNull()
        ->and($table->getActionsColumnLabel())->toBe('Actions')
        ->and($actions)->toHaveCount(1)
        ->and($actions[0])->toBeInstanceOf(ActionGroup::class)
        ->and($actions[0]->getLabel())->toBe('Actions');
});

test('clicking a project row opens its issues and its actions sit in one Actions button', function () {
    $project = Project::factory()->create();
    $table = Livewire::test(ListProjects::class)->instance()->getTable();

    $actions = $table->getRecordActions();

    expect($table->getRecordUrl($project))->toBe(IssueResource::urlForProject($project))
        ->and($table->getRecordAction($project))->toBeNull()
        ->and($table->getActionsColumnLabel())->toBe('Actions')
        ->and($actions)->toHaveCount(1)
        ->and($actions[0])->toBeInstanceOf(ActionGroup::class)
        ->and($actions[0]->getLabel())->toBe('Actions');
});

test('issues can still be opened from the list', function () {
    $issue = Issue::factory()->create();

    Livewire::test(ListIssues::class)
        ->assertTableActionHasUrl('view', route('filament.admin.resources.issues.view', $issue), $issue);
});

test('row actions name what they act on', function () {
    Issue::factory()->create();

    $labels = fn (string $component): array => collect(Livewire::test($component)->instance()->getTable()->getRecordActions()[0]->getActions())
        ->map(fn ($action) => $action->getLabel())
        ->values()
        ->all();

    expect($labels(ListProjects::class))->toBe(['View issues', 'View project', 'Edit project'])
        ->and($labels(ListUsers::class))->toBe(['Edit user'])
        ->and($labels(ListIssues::class))->toContain('View issue')
        ->and($labels(TopIssues::class))->toBe(['View issue']);
});

test('bulk selection checkboxes only show while selecting', function (string $component) {
    $list = Livewire::test($component);

    expect($list->instance()->getTable()->isSelectionEnabled())->toBeFalse();

    $list->callAction(TestAction::make('toggleRecordSelection')->table());

    expect($list->instance()->getTable()->isSelectionEnabled())->toBeTrue();

    $list->callAction(TestAction::make('toggleRecordSelection')->table());

    expect($list->instance()->getTable()->isSelectionEnabled())->toBeFalse();
})->with([
    'issues' => [ListIssues::class],
    'projects' => [ListProjects::class],
    'users' => [ListUsers::class],
]);
