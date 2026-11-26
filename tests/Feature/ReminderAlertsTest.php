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

    // Keep spike alerts out of the way unless a test wants them.
    app(Settings::class)->setMany(['alerts.spike.threshold' => 1000]);
});

function lingering(): RuntimeException
{
    try {
        throw new RuntimeException('Still broken');
    } catch (RuntimeException $exception) {
        return $exception;
    }
}

function sendLingering(Project $project, int $times = 1): void
{
    for ($i = 0; $i < $times; $i++) {
        postEnvelope($project, sentryEnvelope($project, lingering()))->assertOk();
    }
}

/**
 * @return list<string>
 */
function reasonsSentTo(User $user): array
{
    return Notification::sent($user, IssueAlert::class)->map(fn (IssueAlert $alert) => $alert->reason->value)->values()->all();
}

test('reminders default to 24 hours', function () {
    expect(app(Settings::class)->reminderHours())->toBe(24);
});

test('an alert records when the issue last emailed', function () {
    sendLingering($this->project);

    expect(Issue::query()->sole()->last_alerted_at)->not->toBeNull();
});

test('an unresolved issue still happening a day after its last email sends one reminder', function () {
    sendLingering($this->project);

    $this->travel(10)->hours();
    sendLingering($this->project, 3);
    expect(reasonsSentTo($this->user))->toBe(['new']);

    $this->travel(15)->hours();
    sendLingering($this->project, 2);

    expect(reasonsSentTo($this->user))->toBe(['new', 'still_occurring']);

    Notification::assertSentTo($this->user, IssueAlert::class, fn (IssueAlert $alert) => $alert->reason === AlertReason::StillOccurring
        && $alert->detail === '4 events since the last email 1 day ago');
});

test('the reminder repeats each day the issue keeps happening, and an issue that goes quiet never reminds', function () {
    sendLingering($this->project);

    $this->travel(25)->hours();
    sendLingering($this->project);
    $this->travel(25)->hours();
    sendLingering($this->project);

    expect(reasonsSentTo($this->user))->toBe(['new', 'still_occurring', 'still_occurring']);

    // Nothing else arrives for a week: no further emails.
    $this->travel(7)->days();
    expect(reasonsSentTo($this->user))->toHaveCount(3);
});

test('ignored issues never remind', function () {
    sendLingering($this->project);
    Issue::query()->sole()->ignore();

    $this->travel(3)->days();
    sendLingering($this->project, 2);

    expect(reasonsSentTo($this->user))->toBe(['new']);
});

test('a resolved issue coming back sends a regression, not a reminder as well', function () {
    sendLingering($this->project);
    Issue::query()->sole()->resolve();

    $this->travel(3)->days();
    sendLingering($this->project, 2);

    expect(reasonsSentTo($this->user))->toBe(['new', 'regression']);
});

test('a regression restarts the reminder clock', function () {
    sendLingering($this->project);
    $this->travel(20)->hours();
    Issue::query()->sole()->resolve();
    sendLingering($this->project);

    $this->travel(10)->hours();
    sendLingering($this->project);

    expect(reasonsSentTo($this->user))->toBe(['new', 'regression']);
});

test('reminders can be switched off or given a different gap', function () {
    app(Settings::class)->setMany(['alerts.reminder_hours' => 0]);
    sendLingering($this->project);
    $this->travel(5)->days();
    sendLingering($this->project);
    expect(reasonsSentTo($this->user))->toBe(['new']);

    app(Settings::class)->setMany(['alerts.reminder_hours' => 2]);
    sendLingering($this->project);
    expect(reasonsSentTo($this->user))->toBe(['new', 'still_occurring']);

    $this->travel(1)->hours();
    sendLingering($this->project);
    expect(reasonsSentTo($this->user))->toHaveCount(2);
});

test('a spike email counts as the last email, so no reminder follows it straight away', function () {
    app(Settings::class)->setMany(['alerts.spike.threshold' => 5]);
    sendLingering($this->project);

    $this->travel(25)->hours();
    sendLingering($this->project, 6);

    // First event after a day reminds; the burst then spikes; nothing more.
    expect(reasonsSentTo($this->user))->toBe(['new', 'still_occurring', 'spike']);
});

test('an issue from before reminders existed uses when it was first seen', function () {
    sendLingering($this->project);
    Issue::query()->update(['last_alerted_at' => null]);

    $this->travel(25)->hours();
    sendLingering($this->project);

    expect(reasonsSentTo($this->user))->toBe(['new', 'still_occurring']);
});

test('spike emails are flagged as important and other alerts are not', function () {
    $issue = Issue::factory()->for($this->project)->create();

    $headers = function (AlertReason $reason) use ($issue): array {
        $mail = (new IssueAlert($issue, $reason))->toMail($this->user);
        $email = new Symfony\Component\Mime\Email;

        foreach ($mail->callbacks as $callback) {
            $callback($email);
        }

        return [$mail->priority, $email->getHeaders()->get('Importance')?->getBodyAsString()];
    };

    expect($headers(AlertReason::Spike))->toBe([1, 'high'])
        ->and($headers(AlertReason::NewIssue))->toBe([null, null])
        ->and($headers(AlertReason::StillOccurring))->toBe([null, null]);
});

test('the reminder email says still occurring', function () {
    $issue = Issue::factory()->for($this->project)->create(['title' => 'RuntimeException: Still broken']);

    $mail = (new IssueAlert($issue, AlertReason::StillOccurring, detail: '4 events since the last email 1 day ago'))->toMail($this->user);

    expect($mail->subject)->toBe("[{$this->project->name}] Still occurring: RuntimeException: Still broken")
        ->and((string) $mail->render())->toContain('Still occurring in')->toContain('4 events since the last email 1 day ago');
});
