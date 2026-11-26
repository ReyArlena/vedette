<?php

use App\Filament\Widgets\EventsChart;
use App\Filament\Widgets\IssueStatsOverview;
use App\Filament\Widgets\TopIssues;
use App\Filament\Widgets\TopProjectsChart;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Support\EventStats;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setTime(12, 30));
    $this->actingAs(User::factory()->create());
});

/**
 * @return array<string, mixed>
 */
function chartData(?string $filter = null): array
{
    $component = Livewire::test(EventsChart::class);

    if ($filter !== null) {
        $component->set('filter', $filter);
    }

    return (fn () => $this->getData())->call($component->instance());
}

test('the dashboard renders its widgets', function () {
    $this->get('/')
        ->assertOk()
        ->assertSeeLivewire(IssueStatsOverview::class)
        ->assertSeeLivewire(EventsChart::class)
        ->assertSeeLivewire(TopProjectsChart::class)
        ->assertSeeLivewire(TopIssues::class);
});

test('events are counted per hour and per project with empty hours filled in', function () {
    $project = Project::factory()->create();
    $issue = Issue::factory()->for($project)->create();
    Event::factory()->for($issue)->count(3)->create(['received_at' => now()]);
    Event::factory()->for($issue)->create(['received_at' => now()->subHours(2)]);
    Event::factory()->for($issue)->create(['received_at' => now()->subDays(3)]);

    $series = app(EventStats::class)->series('hour', 24);

    expect($series['buckets'])->toHaveCount(24)
        ->and($series['counts'][$project->id][23])->toBe(3)
        ->and($series['counts'][$project->id][21])->toBe(1)
        ->and(array_sum($series['counts'][$project->id]))->toBe(4);
});

test('new issues are counted per day by first seen', function () {
    Issue::factory()->count(2)->create(['first_seen' => now()]);
    Issue::factory()->create(['first_seen' => now()->subDays(2)]);
    Issue::factory()->create(['first_seen' => now()->subDays(10)]);

    expect(app(EventStats::class)->newIssuesPerDay(7))->toBe([0, 0, 0, 0, 1, 0, 2]);
});

test('the events chart draws one line per project in a stable colour', function () {
    [$first, $second] = Project::factory()->count(2)->create();
    Event::factory()->for(Issue::factory()->for($second))->count(5)->create(['received_at' => now()]);

    $onlySecond = chartData();

    expect($onlySecond['datasets'])->toHaveCount(1)
        ->and($onlySecond['datasets'][0]['label'])->toBe($second->name)
        ->and($onlySecond['datasets'][0]['borderColor'])->toBe(EventsChart::PALETTE[1]);

    Event::factory()->for(Issue::factory()->for($first))->create(['received_at' => now()]);
    cache()->flush(); // Dashboard counts are cached for a minute.

    $both = chartData();

    expect(collect($both['datasets'])->pluck('borderColor', 'label')->all())->toBe([
        $first->name => EventsChart::PALETTE[0],
        $second->name => EventsChart::PALETTE[1],
    ]);
});

test('beyond eight projects the quietest fold into Other', function () {
    $projects = Project::factory()->count(9)->create();

    foreach ($projects as $index => $project) {
        Event::factory()->for(Issue::factory()->for($project))->count($index + 1)->create(['received_at' => now()]);
    }

    $labels = collect(chartData()['datasets'])->pluck('label');

    expect($labels)->toHaveCount(8)
        ->and($labels->last())->toBe('Other')
        ->and($labels)->not->toContain($projects[0]->name)
        ->and($labels)->not->toContain($projects[1]->name);
});

test('the events chart can show days', function () {
    $data = chartData('30d');

    expect($data['labels'])->toHaveCount(30)
        ->and($data['labels'][29])->toBe(now()->format('D j M'));
});

test('top issues are ordered by events in the last 24 hours', function () {
    $busy = Issue::factory()->create();
    $quiet = Issue::factory()->create();
    $stale = Issue::factory()->create();
    Event::factory()->for($busy)->count(4)->create(['received_at' => now()]);
    Event::factory()->for($quiet)->create(['received_at' => now()]);
    Event::factory()->for($stale)->count(9)->create(['received_at' => now()->subDays(2)]);

    Livewire::test(TopIssues::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$busy, $quiet], inOrder: true)
        ->assertCanNotSeeTableRecords([$stale]);
});

test('the dashboard charts start on the last 30 days', function (string $chart) {
    Livewire::test($chart)->assertSet('filter', '30d');
})->with([
    'events' => [EventsChart::class],
    'top projects' => [TopProjectsChart::class],
]);

test('top projects are ranked by events in the selected range', function () {
    [$quiet, $busy, $old] = Project::factory()->count(3)->create();
    Event::factory()->for(Issue::factory()->for($quiet))->create(['received_at' => now()]);
    Event::factory()->for(Issue::factory()->for($busy))->count(3)->create(['received_at' => now()]);
    Event::factory()->for(Issue::factory()->for($old))->count(9)->create(['received_at' => now()->subDays(3)]);

    $component = Livewire::test(TopProjectsChart::class)->set('filter', '24h');
    $dayData = (fn () => $this->getData())->call($component->instance());

    expect($dayData['labels'])->toBe([$busy->name, $quiet->name])
        ->and($dayData['datasets'][0]['data'])->toBe([3, 1]);

    $component->set('filter', '7d');
    $weekData = (fn () => $this->getData())->call($component->instance());

    expect($weekData['labels'])->toBe([$old->name, $busy->name, $quiet->name]);
});

test('the events stat counts today from midnight and shows yesterday for comparison', function () {
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->count(5)->create(['received_at' => now()->subHours(2)]);
    Event::factory()->for($issue)->count(3)->create(['received_at' => now()->subHours(20)]);   // yesterday evening
    Event::factory()->for($issue)->count(9)->create(['received_at' => now()->subDays(3)]);

    Livewire::test(IssueStatsOverview::class)
        ->assertSee('Events today')
        ->assertSeeInOrder(['Events today', '5', '3 yesterday']);
});

test('the events stat starts again at midnight', function () {
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->count(4)->create(['received_at' => now()]);

    $this->travelTo(now()->addDay()->startOfDay()->addMinutes(5));
    cache()->flush();

    Livewire::test(IssueStatsOverview::class)->assertSeeInOrder(['Events today', '0', '4 yesterday']);
});

test('the events stat says when yesterday had none', function () {
    Livewire::test(IssueStatsOverview::class)->assertSee('None yesterday');
});

test('the events chart draws a smooth line with a faint fill in the same colour', function () {
    $dataset = chartData()['datasets'][0];

    expect($dataset['cubicInterpolationMode'])->toBe('monotone')
        ->and($dataset['fill'])->toBe('start')
        ->and($dataset['borderColor'])->toBe('#89b4fa')
        ->and($dataset['backgroundColor'])->toBe('rgba(137, 180, 250, 0.1)');
});
