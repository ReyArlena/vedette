<?php

use App\Enums\AlertReason;
use App\Jobs\CheckIssueSpike;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\IssueAlert;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Notification::fake();
    Queue::fake([CheckIssueSpike::class]);

    $this->user = User::factory()->create();
    $this->project = Project::factory()->create();

    app(Settings::class)->setMany([
        'alerts.spike.threshold' => 5,
        'alerts.spike.window_minutes' => 10,
        'alerts.spike.mute_minutes' => 60,
    ]);
});

function errorA(): RuntimeException
{
    try {
        throw new RuntimeException('Error A');
    } catch (RuntimeException $exception) {
        return $exception;
    }
}

function errorB(): LogicException
{
    try {
        throw new LogicException('Error B');
    } catch (LogicException $exception) {
        return $exception;
    }
}

/**
 * Send the same error several times to a project.
 */
function sendTimes(Project $project, Closure $error, int $times): void
{
    for ($i = 0; $i < $times; $i++) {
        postEnvelope($project, sentryEnvelope($project, $error()))->assertOk();
    }
}

function spikeAlertsFor(User $user): int
{
    return Notification::sent($user, IssueAlert::class)
        ->filter(fn (IssueAlert $alert) => $alert->reason === AlertReason::Spike)
        ->count();
}

test('fewer events than the threshold send only the new issue email', function () {
    sendTimes($this->project, fn () => errorA(), 4);

    Notification::assertSentToTimes($this->user, IssueAlert::class, 1);
    expect(spikeAlertsFor($this->user))->toBe(0);
});

test('reaching the threshold sends one spike email and mutes the issue', function () {
    sendTimes($this->project, fn () => errorA(), 50);

    expect(spikeAlertsFor($this->user))->toBe(1);
    Notification::assertSentToTimes($this->user, IssueAlert::class, 2);

    Notification::assertSentTo($this->user, IssueAlert::class, fn (IssueAlert $alert) => $alert->reason === AlertReason::Spike
        && $alert->detail === '5 events in the last 10 minutes');

    Queue::assertPushed(CheckIssueSpike::class, 1);
});

test('a busy error does not silence other errors in the same project', function () {
    sendTimes($this->project, fn () => errorA(), 20);
    sendTimes($this->project, fn () => errorB(), 1);

    Notification::assertSentTo($this->user, IssueAlert::class, fn (IssueAlert $alert) => $alert->reason === AlertReason::NewIssue
        && $alert->issue->title === 'LogicException: Error B');
});

test('a busy error does not silence the same error in another project', function () {
    $other = Project::factory()->create();

    sendTimes($this->project, fn () => errorA(), 20);
    sendTimes($other, fn () => errorA(), 5);

    $alertedProjects = Notification::sent($this->user, IssueAlert::class)
        ->filter(fn (IssueAlert $alert) => $alert->reason === AlertReason::Spike)
        ->map(fn (IssueAlert $alert) => $alert->issue->project_id)
        ->sort()
        ->values()
        ->all();

    expect($alertedProjects)->toBe(collect([$this->project->id, $other->id])->sort()->values()->all());
});

test('events spread over more than the window are not a spike', function () {
    for ($i = 0; $i < 6; $i++) {
        postEnvelope($this->project, sentryEnvelope($this->project, errorA()))->assertOk();
        $this->travel(3)->minutes();
    }

    expect(spikeAlertsFor($this->user))->toBe(0);
});

test('an issue still busy after the pause sends one more spike email', function () {
    sendTimes($this->project, fn () => errorA(), 5);
    $job = Queue::pushed(CheckIssueSpike::class)->first();

    $this->travel(30)->minutes();
    sendTimes($this->project, fn () => errorA(), 12);
    $this->travel(31)->minutes();

    $job->handle(app(\App\Support\AlertDispatcher::class));

    expect(spikeAlertsFor($this->user))->toBe(2);
    Notification::assertSentTo($this->user, IssueAlert::class, fn (IssueAlert $alert) => $alert->detail === '12 events in the last 61 minutes');
    Queue::assertPushed(CheckIssueSpike::class, 2);
});

test('an issue that calmed down unmutes without another email', function () {
    sendTimes($this->project, fn () => errorA(), 5);
    $job = Queue::pushed(CheckIssueSpike::class)->first();
    $issue = Issue::query()->sole();

    $this->travel(61)->minutes();
    $job->handle(app(\App\Support\AlertDispatcher::class));

    expect(spikeAlertsFor($this->user))->toBe(1)
        ->and(cache()->has(\App\Support\AlertDispatcher::muteKey($issue)))->toBeFalse();
});

test('ignored issues never send spike emails', function () {
    sendTimes($this->project, fn () => errorA(), 1);
    Issue::query()->sole()->ignore();

    sendTimes($this->project, fn () => errorA(), 10);

    expect(spikeAlertsFor($this->user))->toBe(0);
});

test('spike alerts can be switched off', function () {
    app(Settings::class)->setMany(['alerts.spike.enabled' => false]);

    sendTimes($this->project, fn () => errorA(), 10);

    expect(spikeAlertsFor($this->user))->toBe(0);
});
