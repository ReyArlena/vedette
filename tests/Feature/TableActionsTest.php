<?php

use App\Filament\Resources\Issues\Pages\ListIssues;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Widgets\TopIssues;
use App\Models\Event;
use App\Models\Issue;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

dataset('tables', [
    'projects' => [ListProjects::class, fn () => Issue::factory()->create()->project],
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

    expect($labels(ListProjects::class))->toBe(['View project', 'View issues', 'Edit project'])
        ->and($labels(ListUsers::class))->toBe(['Edit user'])
        ->and($labels(ListIssues::class))->toContain('View issue')
        ->and($labels(TopIssues::class))->toBe(['View issue']);
});
