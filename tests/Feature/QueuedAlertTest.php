<?php

use App\Jobs\CheckIssueSpike;
use App\Jobs\ProcessEvent;
use App\Jobs\ReportDroppedEvent;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\EventDroppedAlert;
use App\Notifications\IssueAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['queue.default' => 'database']);
});

test('a queued alert for an issue deleted before sending is dropped, not failed', function () {
    $issue = Issue::factory()->create();
    User::factory()->create()->notify(new IssueAlert($issue));
    expect(DB::table('jobs')->count())->toBe(1);

    $issue->delete();
    $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'alerts', '--once' => true]);

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('a queued alert for a deleted project is dropped too', function () {
    $issue = Issue::factory()->create();
    User::factory()->create()->notify(new IssueAlert($issue));

    $issue->project->delete();
    $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'alerts', '--once' => true]);

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('alert emails are queued on the alerts queue, away from events', function () {
    $user = User::factory()->create();

    $user->notify(new IssueAlert(Issue::factory()->create()));
    $user->notify(new EventDroppedAlert(Project::factory()->create(), 2048, 1024));

    expect(DB::table('jobs')->pluck('queue')->all())->toBe(['alerts', 'alerts']);
});

test('the jobs that decide on alerts use the alerts queue, and events do not', function () {
    Queue::fake([CheckIssueSpike::class, ReportDroppedEvent::class, ProcessEvent::class]);

    CheckIssueSpike::dispatch(1, now()->getTimestamp(), 1);
    ReportDroppedEvent::dispatch(1, 2048, 1024);
    ProcessEvent::dispatch(1, '{}');

    Queue::assertPushedOn('alerts', CheckIssueSpike::class);
    Queue::assertPushedOn('alerts', ReportDroppedEvent::class);
    Queue::assertPushedOn('default', ProcessEvent::class);
});

test('horizon runs a supervisor for the alerts queue', function () {
    $queues = collect(config('horizon.defaults'))->pluck('queue')->flatten();

    expect($queues)->toContain(config('vedette.alerts.queue'))
        ->and(config('horizon.defaults.supervisor-1.queue'))->not->toContain(config('vedette.alerts.queue'));
});
