<?php

use App\Ingest\OversizedEventHints;
use App\Jobs\ReportDroppedEvent;
use App\Models\Event;
use App\Models\Project;
use App\Models\User;
use App\Notifications\EventDroppedAlert;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Notification::fake();

    $this->project = Project::factory()->create(['name' => 'Storefront']);
    $this->user = User::factory()->create();
});

/**
 * A real SDK envelope for an exception, padded with a huge "extra" value so
 * the event item is about $kilobytes large.
 */
function oversizedEnvelope(Project $project, int $kilobytes, string $message = 'Checkout exploded'): string
{
    $envelope = sentryEnvelope($project, new RuntimeException($message), ['release' => 'v9.9.9', 'server_name' => 'web-1']);

    [$header, $itemHeader, $payload] = explode("\n", $envelope, 3);

    $padded = substr(rtrim($payload), 0, -1).',"extra":{"dump":"'.str_repeat('x', $kilobytes * 1024).'"}}';

    return implode("\n", [$header, $itemHeader, $padded]);
}

test('events are limited to 1 MB by default', function () {
    expect(app(Settings::class)->ingestMaxEventBytes())->toBe(1024 * 1024);
});

test('an event under the limit is stored as usual', function () {
    postEnvelope($this->project, oversizedEnvelope($this->project, 200))->assertOk();

    expect(Event::query()->count())->toBe(1);
    Notification::assertNotSentTo($this->user, EventDroppedAlert::class);
});

test('an event over the limit is dropped and users are emailed what is known about it', function () {
    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))
        ->assertStatus(413)
        ->assertJsonPath('detail', 'The event is larger than the maximum event size and was dropped.');

    expect(Event::query()->count())->toBe(0);

    Notification::assertSentTo($this->user, EventDroppedAlert::class, function (EventDroppedAlert $alert) {
        $html = (string) $alert->toMail($this->user)->render();

        expect($alert->project->is($this->project))->toBeTrue()
            ->and($alert->bytes)->toBeGreaterThan(1100 * 1024)
            ->and($alert->limitBytes)->toBe(1024 * 1024)
            ->and($alert->hints)->toMatchArray([
                'Exception' => 'RuntimeException: Checkout exploded',
                'Environment' => 'testing',
                'Release' => 'v9.9.9',
                'Server' => 'web-1',
                'Platform' => 'php',
            ])
            ->and($alert->hints['Event ID'])->toMatch('/^[0-9a-f]{32}$/')
            ->and($alert->hints['SDK'])->toStartWith('sentry.php')
            ->and($html)->toContain('Storefront')
            ->toContain('RuntimeException: Checkout exploded')
            ->toContain('1 MB')
            ->toContain('/settings');

        return true;
    });
});

test('the size limit can be changed or switched off in settings', function () {
    app(Settings::class)->setMany(['ingest.max_event_kb' => 100]);
    postEnvelope($this->project, oversizedEnvelope($this->project, 200))->assertStatus(413);

    app(Settings::class)->setMany(['ingest.max_event_kb' => 0]);
    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))->assertOk();

    expect(Event::query()->count())->toBe(1);
});

test('a project emails about dropped events at most once per notice window, then reports how many more', function () {
    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))->assertStatus(413);
    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))->assertStatus(413);
    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))->assertStatus(413);

    Notification::assertSentToTimes($this->user, EventDroppedAlert::class, 1);

    $this->travel(61)->minutes();
    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))->assertStatus(413);

    Notification::assertSentToTimes($this->user, EventDroppedAlert::class, 2);
    Notification::assertSentTo($this->user, EventDroppedAlert::class, fn (EventDroppedAlert $alert) => $alert->othersDropped === 2);
});

test('another project is still told about its own dropped events', function () {
    $other = Project::factory()->create();

    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))->assertStatus(413);
    postEnvelope($other, oversizedEnvelope($other, 1100))->assertStatus(413);

    Notification::assertSentToTimes($this->user, EventDroppedAlert::class, 2);
});

test('nobody is emailed about dropped events when alerts are off or they opted out', function () {
    $this->user->update(['receives_alerts' => false]);
    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))->assertStatus(413);
    Notification::assertNothingSent();

    $this->user->update(['receives_alerts' => true]);
    app(Settings::class)->setMany(['alerts.enabled' => false]);
    postEnvelope(Project::factory()->create(), oversizedEnvelope($this->project, 1100));
    Notification::assertNothingSent();
});

test('the legacy store endpoint enforces the size limit too', function () {
    $body = json_encode(['message' => 'Legacy and huge', 'environment' => 'production', 'extra' => str_repeat('x', 1100 * 1024)]);

    $this->call('POST', "/api/{$this->project->id}/store/", [], [], [], [
        'HTTP_X_SENTRY_AUTH' => 'Sentry sentry_key='.$this->project->public_key,
    ], $body)->assertStatus(413);

    expect(Event::query()->count())->toBe(0);
    Notification::assertSentTo($this->user, EventDroppedAlert::class, fn (EventDroppedAlert $alert) => $alert->hints['Message'] === 'Legacy and huge'
        && $alert->hints['Environment'] === 'production');
});

test('the notice is queued, so the ingest request does no email work itself', function () {
    Queue::fake();

    postEnvelope($this->project, oversizedEnvelope($this->project, 1100))->assertStatus(413);

    Queue::assertPushed(ReportDroppedEvent::class, fn (ReportDroppedEvent $job) => $job->projectId === $this->project->id);
});

test('reading details from a payload never fails, whatever it contains', function (string $payload) {
    expect(OversizedEventHints::extract($payload, ['sdk' => 'not an array', 'event_id' => ['nope']]))->toBeArray();
})->with([
    'empty' => '',
    'binary' => random_bytes(4096),
    'not json' => str_repeat('"exception":{"type":"', 5000),
    'unterminated string' => '{"environment":"'.str_repeat('a', 100000),
    'escapes' => '{"environment":"pro\\"d\\\\","release":"\\u00e9\\ud83d","exception":{"values":[{"type":"A\\\\B","value":"line\\nbreak"}]}}',
    'huge' => '{"message":"'.str_repeat('m', 3 * 1024 * 1024).'","environment":"late"}',
]);

test('details read from a payload are trimmed to a sensible length', function () {
    $hints = OversizedEventHints::extract('{"environment":"'.str_repeat('e', 350).'","release":"'.str_repeat('r', 5000).'","transaction":"GET /checkout"}');

    expect(strlen($hints['Environment']))->toBe(300)
        ->and($hints)->not->toHaveKey('Release')
        ->and($hints['Transaction'])->toBe('GET /checkout');
});
