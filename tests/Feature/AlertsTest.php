<?php

use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\IssueAlert;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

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

    Notification::assertSentTo($this->users, IssueAlert::class, fn (IssueAlert $alert) => ! $alert->isRegression);
});

test('repeat events of an open issue do not alert again', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertSentToTimes($this->users->first(), IssueAlert::class, 1);
});

test('a regression alerts once the throttle window has passed', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
    Issue::query()->sole()->resolve();

    $this->travel(61)->minutes();
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertSentTo($this->users->first(), IssueAlert::class, fn (IssueAlert $alert) => $alert->isRegression);
    Notification::assertSentToTimes($this->users->first(), IssueAlert::class, 2);
});

test('a flapping issue alerts at most once per throttle window', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
    Issue::query()->sole()->resolve();
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertSentToTimes($this->users->first(), IssueAlert::class, 1);
});

test('alerts can be turned off', function () {
    config(['vedette.alerts.enabled' => false]);

    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();

    Notification::assertNothingSent();
});

test('the alert email links to the issue', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, sameFailure()))->assertOk();
    $issue = Issue::query()->sole();

    $mail = (new IssueAlert($issue))->toMail($this->users->first());

    expect($mail->subject)->toContain('New issue: RuntimeException: Stock sync failed')
        ->and($mail->actionUrl)->toEndWith("/admin/issues/{$issue->id}");
});
