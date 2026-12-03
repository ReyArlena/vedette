<?php

use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Filament\Resources\Issues\IssueResource;
use App\Filament\Resources\Issues\Pages\ListIssues;
use App\Filament\Resources\Issues\Pages\ViewIssue;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\IssueAlert;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('guests are sent to the login page', function () {
    auth()->logout();

    $this->get(IssueResource::getUrl('index'))->assertRedirect('/login');
});

test('the issue list shows unresolved issues by default', function () {
    $open = Issue::factory()->create();
    $resolved = Issue::factory()->resolved()->create();

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$open])
        ->assertCanNotSeeTableRecords([$resolved]);
});

test('the issue list can be filtered by project', function () {
    $project = Project::factory()->create();
    $mine = Issue::factory()->for($project)->create();
    $other = Issue::factory()->create();

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->filterTable('project_id', $project->id)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

test('choosing a project in the toolbar dropdown filters the list and sets the Project filter', function () {
    $project = Project::factory()->create();
    $mine = Issue::factory()->for($project)->create();
    $other = Issue::factory()->create();

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->assertSchemaStateSet(['value' => null], 'projectSwitcher')
        ->set('tableFilters.project_id.value', $project->id)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other])
        ->assertSet('tableDeferredFilters.project_id.value', $project->id);
});

test('the toolbar dropdown follows the Project filter', function () {
    $project = Project::factory()->create();

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->filterTable('project_id', $project->id)
        ->assertSchemaStateSet(['value' => $project->id], 'projectSwitcher');
});

test('choosing all projects in the toolbar dropdown clears the Project filter', function () {
    $project = Project::factory()->create();
    $mine = Issue::factory()->for($project)->create();
    $other = Issue::factory()->create();

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->filterTable('project_id', $project->id)
        ->set('tableFilters.project_id.value', '')
        ->assertCanSeeTableRecords([$mine, $other])
        ->assertSet('tableDeferredFilters.project_id.value', '');
});

test('the toolbar status dropdown starts on unresolved and changes the Status filter', function () {
    $open = Issue::factory()->create();
    $resolved = Issue::factory()->resolved()->create();

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->assertSchemaStateSet(['value' => IssueStatus::Unresolved->value], 'statusSwitcher')
        ->set('tableFilters.status.value', IssueStatus::Resolved->value)
        ->assertCanSeeTableRecords([$resolved])
        ->assertCanNotSeeTableRecords([$open])
        ->assertSet('tableDeferredFilters.status.value', IssueStatus::Resolved->value);
});

test('choosing any status in the toolbar dropdown shows every issue', function () {
    $open = Issue::factory()->create();
    $resolved = Issue::factory()->resolved()->create();

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->set('tableFilters.status.value', '')
        ->assertCanSeeTableRecords([$open, $resolved]);
});

test('the toolbar level dropdown changes the Level filter', function () {
    $warning = Issue::factory()->create(['level' => Level::Warning]);
    $error = Issue::factory()->create(['level' => Level::Error]);

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->assertSchemaStateSet(['value' => null], 'levelSwitcher')
        ->set('tableFilters.level.value', Level::Warning->value)
        ->assertCanSeeTableRecords([$warning])
        ->assertCanNotSeeTableRecords([$error])
        ->assertSet('tableDeferredFilters.level.value', Level::Warning->value);
});

test('the toolbar dropdowns take the colour of the status and level they filter on', function () {
    $list = Livewire::test(ListIssues::class)
        ->loadTable()
        ->set('tableFilters.status.value', IssueStatus::Ignored->value)
        ->set('tableFilters.level.value', Level::Warning->value);

    expect($list->instance()->statusSwitcherColor())->toBe('info')
        ->and($list->instance()->levelSwitcherColor())->toBe('warning');

    $list->set('tableFilters.status.value', '')->set('tableFilters.level.value', '');

    expect($list->instance()->statusSwitcherColor())->toBeNull()
        ->and($list->instance()->levelSwitcherColor())->toBeNull();
});

test('issues can be resolved from the list', function () {
    $issue = Issue::factory()->create();

    Livewire::test(ListIssues::class)
        ->callAction(TestAction::make('resolve')->table($issue));

    expect($issue->fresh()->status)->toBe(IssueStatus::Resolved);
});

test('the project dropdown lists every project, not only the first fifty', function () {
    Project::factory()->count(2)->create();

    $dropdown = Livewire::test(ListIssues::class)->instance()->getSchema('projectSwitcher')->getComponent('value');

    expect($dropdown->getOptionsLimit())->toBe(0)
        ->and($dropdown->getOptions())->toHaveCount(3);
});

test('filters are not remembered between visits to the issues list', function () {
    $project = Project::factory()->create();

    Livewire::test(ListIssues::class)
        ->set('tableFilters.project_id.value', $project->id)
        ->set('tableFilters.status.value', IssueStatus::Ignored->value)
        ->call('updatedTableFilters');

    Livewire::test(ListIssues::class)
        ->assertSet('tableFilters.project_id.value', null)
        ->assertSet('tableFilters.status.value', IssueStatus::Unresolved->value);
});

test('a link to the issues of a deleted project shows every project', function () {
    $deleted = Project::factory()->create();
    $issue = Issue::factory()->create();
    $link = ['filters' => ['project_id' => ['value' => $deleted->id]]];

    Livewire::withQueryParams($link)->test(ListIssues::class)
        ->loadTable()
        ->assertSet('tableFilters.project_id.value', $deleted->id)
        ->assertCanNotSeeTableRecords([$issue]);

    $deleted->delete();

    Livewire::withQueryParams($link)->test(ListIssues::class)
        ->loadTable()
        ->assertSet('tableFilters.project_id.value', null)
        ->assertCanSeeTableRecords([$issue]);
});

test('issues can be bulk ignored', function () {
    $issues = Issue::factory()->count(2)->create();

    Livewire::test(ListIssues::class)
        ->selectTableRecords($issues)
        ->callAction(TestAction::make('ignore')->table()->bulk());

    expect(Issue::query()->where('status', IssueStatus::Ignored)->count())->toBe(2);
});

test('the issue page renders the latest event with its stack trace', function () {
    $project = Project::factory()->create();

    postEnvelope($project, sentryEnvelope($project, new RuntimeException('First failure')))->assertOk();
    $issue = Issue::query()->sole();

    $this->get(IssueResource::getUrl('view', ['record' => $issue]))
        ->assertOk()
        ->assertSee('RuntimeException')
        ->assertSee('First failure')
        ->assertSee('IssuePagesTest.php')
        ->assertSee('Event 1 of 1');
});

test('the issue page can step through events', function () {
    $issue = Issue::factory()->create(['times_seen' => 3]);
    $oldest = Event::factory()->for($issue)->create(['received_at' => now()->subMinutes(2)]);
    $middle = Event::factory()->for($issue)->create(['received_at' => now()->subMinute()]);
    $newest = Event::factory()->for($issue)->create(['received_at' => now()]);

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])
        ->assertSet('currentEvent.id', $newest->id)
        ->assertSee('Event 1 of 3')
        ->call('showEvent', $middle->id)
        ->assertSet('currentEvent.id', $middle->id)
        ->assertSee('Event 2 of 3')
        ->assertSet('eventNavigation.older', $oldest->id)
        ->assertSet('eventNavigation.newer', $newest->id)
        ->call('showEvent', null)
        ->assertSet('currentEvent.id', $newest->id);
});

test('an issue can be resolved from its page', function () {
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->create();

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])
        ->callAction('resolve');

    expect($issue->fresh()->status)->toBe(IssueStatus::Resolved);
});

test('the button that reopens an issue is named after what it undoes', function (IssueStatus $status, string $label) {
    $issue = Issue::factory()->create(['status' => $status]);
    Event::factory()->for($issue)->create();

    Livewire::test(ListIssues::class)
        ->set('tableFilters.status.value', $status->value)
        ->assertActionHasLabel(TestAction::make('unresolve')->table($issue), $label);

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])
        ->assertActionHasLabel('unresolve', $label)
        ->callAction('unresolve');

    expect($issue->fresh()->status)->toBe(IssueStatus::Unresolved);
})->with([
    'ignored' => [IssueStatus::Ignored, 'Stop ignoring'],
    'resolved' => [IssueStatus::Resolved, 'Mark unresolved'],
]);

test('message events render their message', function () {
    $issue = Issue::factory()->create(['title' => 'Queue backlog']);
    Event::factory()->for($issue)->create(['payload' => ['message' => 'Queue backlog is growing']]);

    $this->get(IssueResource::getUrl('view', ['record' => $issue]))
        ->assertOk()
        ->assertSee('Queue backlog is growing');
});

test('the issues list shows the level and status above the title in the Issue column', function () {
    $issue = Issue::factory()->create(['title' => 'Queue backlog', 'level' => Level::Fatal]);

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->assertTableColumnExists('title', fn (TextColumn $column): bool => $column->getLabel() === 'Issue', $issue)
        ->assertSeeInOrder(['Fatal', 'Unresolved', 'Queue backlog']);
});

test('the issues list shows how long ago an issue was first seen', function () {
    $this->freezeTime();

    $issue = Issue::factory()->create(['first_seen' => now()->subDays(3), 'last_seen' => now()]);

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->assertTableColumnFormattedStateSet('first_seen', '3 days', $issue);
});

test('the project column is hidden while the list is filtered to one project', function () {
    $project = Project::factory()->create();
    Issue::factory()->for($project)->create();

    Livewire::test(ListIssues::class)
        ->loadTable()
        ->assertTableColumnVisible('project.name')
        ->set('tableFilters.project_id.value', $project->id)
        ->assertTableColumnHidden('project.name')
        ->set('tableFilters.project_id.value', '')
        ->assertTableColumnVisible('project.name');
});

test('the issue list heading names the filtered project', function () {
    $project = Project::factory()->create(['name' => 'Storefront']);

    Livewire::test(ListIssues::class)
        ->assertSee('Issues')
        ->assertDontSee('Issues: Storefront')
        ->filterTable('project_id', $project->id)
        ->assertSee('Issues: Storefront')
        ->removeTableFilter('project_id')
        ->assertDontSee('Issues: Storefront');
});

test('the issue page names its project above the heading, linking to the project\'s issues', function () {
    $project = Project::factory()->create(['name' => 'Storefront']);
    $issue = Issue::factory()->for($project)->create(['title' => 'Checkout failed']);
    Event::factory()->for($issue)->create();

    $this->get(IssueResource::getUrl('view', ['record' => $issue]))
        ->assertOk()
        ->assertSeeInOrder(['href="'.e(IssueResource::urlForProject($project)).'"', 'Storefront', 'fi-header-heading'], false);
});

test('pages show no breadcrumbs', function () {
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->create();

    $this->get(IssueResource::getUrl('view', ['record' => $issue]))
        ->assertOk()
        ->assertDontSee('fi-breadcrumbs');
});

test('the issue page shows the request url of the event', function () {
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->create([
        'payload' => ['request' => ['method' => 'POST', 'url' => 'https://shop.test/checkout']],
    ]);

    $this->get(IssueResource::getUrl('view', ['record' => $issue]))
        ->assertOk()
        ->assertSee('href="https://shop.test/checkout"', false);
});

test('the issue page never links a non http request url', function () {
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->create([
        'payload' => ['request' => ['url' => 'javascript:alert(1)']],
    ]);

    $this->get(IssueResource::getUrl('view', ['record' => $issue]))
        ->assertOk()
        ->assertDontSee('href="javascript:', false);
});

test('the email button sends the alert for the shown event to you only, as often as you like', function () {
    Notification::fake();
    $colleague = User::factory()->create();

    $issue = Issue::factory()->create();
    $older = Event::factory()->for($issue)->create(['received_at' => now()->subMinute()]);
    Event::factory()->for($issue)->create(['received_at' => now()]);

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])
        ->call('showEvent', $older->id)
        ->callAction('email')
        ->callAction('email');

    Notification::assertSentToTimes(auth()->user(), IssueAlert::class, 2);
    Notification::assertSentTo(auth()->user(), IssueAlert::class, fn ($alert) => $alert->event->is($older));
    Notification::assertNotSentTo($colleague, IssueAlert::class);
});

test('the email button queues its email on the alerts queue, like a real alert', function () {
    config(['queue.default' => 'database']);
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->create();

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])
        ->callAction('email')
        ->assertNotified('Alert email queued for '.auth()->user()->email);

    expect(DB::table('jobs')->where('queue', config('vedette.alerts.queue'))->count())->toBe(1);
});

test('the panel is always dark with no theme switcher', function () {
    $this->get(IssueResource::getUrl('index'))
        ->assertOk()
        ->assertSee('<html', false)
        ->assertSeeInOrder(['<html', 'class="', 'dark'], false)
        ->assertDontSee('theme-switcher', false);
});

test('the sidebar links to horizon in a new tab', function () {
    $this->get(IssueResource::getUrl('index'))
        ->assertOk()
        ->assertSeeInOrder(['href="'.url('horizon').'"', 'target="_blank"'], false);
});

test('the sidebar is grouped into monitoring and platform sections', function () {
    $this->get(IssueResource::getUrl('index'))
        ->assertOk()
        ->assertSeeInOrder(['Dashboard', 'Monitoring', 'Projects', 'Issues', 'Platform', 'Horizon', 'Users', 'API tokens', 'Settings']);
});

test('responses tell crawlers not to index and robots.txt disallows everything', function () {
    $this->get(IssueResource::getUrl('index'))
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet')
        ->assertSee('<meta name="robots" content="noindex, nofollow, noarchive">', false);

    auth()->logout();
    $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
    $this->getJson('/api/v1/projects')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');

    expect(file_get_contents(public_path('robots.txt')))->toBe("User-agent: *\nDisallow: /\n");
});

test('a project\'s issues link keeps the unresolved filter', function () {
    $project = Project::factory()->create();
    $open = Issue::factory()->for($project)->create();
    $resolved = Issue::factory()->for($project)->resolved()->create();
    $otherProject = Issue::factory()->create();

    parse_str((string) parse_url(IssueResource::urlForProject($project), PHP_URL_QUERY), $query);

    Livewire::withQueryParams($query)
        ->test(ListIssues::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$open])
        ->assertCanNotSeeTableRecords([$resolved, $otherProject]);
});

test('after pruning, the event counter matches the events still stored', function () {
    app(Settings::class)->setMany(['retention.days' => 30]);

    $issue = Issue::factory()->create(['times_seen' => 50, 'first_seen' => now()->subDays(90)]);
    Event::factory()->for($issue)->count(2)->create(['received_at' => now()]);

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])->assertSee('Event 1 of 2');
});

test('while retention is off, the event counter shows the lifetime count', function () {
    $issue = Issue::factory()->create(['times_seen' => 50, 'first_seen' => now()->subDays(90)]);
    Event::factory()->for($issue)->count(2)->create(['received_at' => now()]);

    Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])->assertSee('Event 1 of 50');
});

test('urls are always generated as https and forwarded headers from a proxy are trusted', function () {
    expect(route('magic-link.issue', ['issue' => 1, 'user' => 1]))->toStartWith('https://');

    $seen = [];
    Route::get('/_proxy-check', function () use (&$seen) {
        $seen = ['ip' => request()->ip(), 'secure' => request()->isSecure(), 'host' => request()->getHost()];

        return 'ok';
    });

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->get('http://internal.local/_proxy-check', [
        'X-Forwarded-For' => '203.0.113.9',
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'vedette.example.com',
    ])->assertOk();

    expect($seen)->toBe(['ip' => '203.0.113.9', 'secure' => true, 'host' => 'vedette.example.com']);
});

test('the panel and login page show the logo, sized so the top bar keeps its height', function () {
    expect(file_exists(public_path('images/logo.png')))->toBeTrue();

    $this->get(IssueResource::getUrl('index'))
        ->assertOk()
        ->assertSee('images/logo.png', false)
        ->assertSee('height: 1.75rem', false)
        ->assertSee('alt="Vedette logo"', false)
        ->assertSee('images/favicon.png', false);

    expect(filesize(public_path('favicon.ico')))->toBeGreaterThan(0)
        ->and(file_exists(public_path('images/favicon.png')))->toBeTrue();

    auth()->logout();

    $this->get('/login')
        ->assertOk()
        ->assertSee('images/logo.png', false)
        ->assertSee('height: 2.75rem', false);
});
