<?php

use App\Enums\AlertReason;
use App\Jobs\CheckIssueSpike;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\IssueAlert;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Notification::fake();
    Queue::fake([CheckIssueSpike::class]);

    $this->project = Project::factory()->create();
    $this->users = User::factory()->count(2)->create();
});

function sameFailure(): RuntimeException
{
    try {
        throw new RuntimeException('Stock sync failed');
    } catch (RuntimeException $exception) {
        return $exception;
    }
}

test('users are alerted about a new issue', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertSentTo($this->users, IssueAlert::class, fn (IssueAlert $alert) => $alert->reason === AlertReason::NewIssue);
});

test('repeat events of an open issue do not alert again', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertSentToTimes($this->users->first(), IssueAlert::class, 1);
});

test('a regression always alerts, even straight after the first alert', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
    Issue::query()->sole()->resolve();

    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertSentTo($this->users->first(), IssueAlert::class, fn (IssueAlert $alert) => $alert->reason === AlertReason::Regression);
    Notification::assertSentToTimes($this->users->first(), IssueAlert::class, 2);
});

test('every regression alerts, but further events of the reopened issue do not', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
    $issue = Issue::query()->sole();

    foreach (range(1, 2) as $round) {
        $issue->refresh()->resolve();
        postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
        postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
    }

    $regressions = Notification::sent($this->users->first(), IssueAlert::class)
        ->filter(fn (IssueAlert $alert) => $alert->reason === AlertReason::Regression);

    expect($regressions)->toHaveCount(2);
});

test('users who opted out are not alerted', function () {
    $optedOut = User::factory()->create(['receives_alerts' => false]);

    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertSentTo($this->users, IssueAlert::class);
    Notification::assertNotSentTo($optedOut, IssueAlert::class);
});

test('alerts can be turned off', function () {
    config(['vedette.alerts.enabled' => false]);

    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertNothingSent();
});

test('the alert email shows the issue, request url and event details', function () {
    $issue = Issue::factory()->for($this->project)->create(['title' => 'RuntimeException: Stock sync failed']);
    $event = Event::factory()->for($issue)->create([
        'environment' => 'production',
        'payload' => [
            'request' => ['method' => 'POST', 'url' => 'https://shop.test/checkout'],
            'tags' => ['tenant' => 'acme'],
            'contexts' => [
                'os' => ['name' => 'Linux'],
                'runtime' => ['name' => 'php', 'version' => '8.5.0'],
            ],
        ],
    ]);

    $mail = (new IssueAlert($issue, event: $event))->toMail($this->users->first());
    $html = (string) $mail->render();

    expect($mail->subject)->toBe("[{$this->project->name}] New issue: RuntimeException: Stock sync failed")
        ->and($html)
        ->toContain('RuntimeException: Stock sync failed')
        ->toContain('href="https://shop.test/checkout"')
        ->toContain("/magic/issues/{$issue->id}/{$this->users->first()->id}?")
        ->toContain('Tags')->toContain('tenant')->toContain('acme')
        ->toContain('OS')->toContain('Linux')
        ->toContain('Runtime')->toContain('8.5.0')
        ->not->toContain('Regards')
        ->not->toContain('All rights reserved');
});

test('the alert email shows the route or command when there is no request', function () {
    $issue = Issue::factory()->for($this->project)->create();
    $event = Event::factory()->for($issue)->create(['payload' => ['transaction' => 'vedette:test-event']]);

    $html = (string) (new IssueAlert($issue, event: $event))->toMail($this->users->first())->render();

    expect($html)->toContain('vedette:test-event');
});

test('request urls that are not http are never linked', function () {
    $issue = Issue::factory()->for($this->project)->create();
    $event = Event::factory()->for($issue)->create([
        'payload' => ['request' => ['url' => 'javascript:alert(1)']],
    ]);

    $html = (string) (new IssueAlert($issue, event: $event))->toMail($this->users->first())->render();

    expect($html)->toContain('javascript:alert(1)')
        ->not->toContain('href="javascript:');
});
