<?php

use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Jobs\ProcessEvent;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Support\Settings;
use Illuminate\Support\Facades\Queue;

/**
 * Throw from a fixed spot so repeated calls share a stack trace.
 */
function checkoutFailure(string $message = 'Payment gateway timed out'): RuntimeException
{
    try {
        throw new RuntimeException($message);
    } catch (RuntimeException $exception) {
        return $exception;
    }
}

beforeEach(function () {
    $this->project = Project::factory()->create();
});

test('an exception sent by the sentry sdk becomes an issue with its event', function () {
    $body = sentryEnvelope($this->project, checkoutFailure(), ['release' => 'v1.2.0']);

    $response = postEnvelope($this->project, $body);

    $event = Event::query()->sole();
    $response->assertOk()->assertJson(['id' => $event->event_id]);

    $issue = $event->issue;

    expect($issue->title)->toBe('RuntimeException: Payment gateway timed out')
        ->and($issue->culprit)->toContain('checkoutFailure')
        ->and($issue->level)->toBe(Level::Error)
        ->and($issue->times_seen)->toBe(1)
        ->and($issue->last_release)->toBe('v1.2.0')
        ->and($event->environment)->toBe('testing')
        ->and($event->release)->toBe('v1.2.0')
        ->and($event->platform)->toBe('php')
        ->and($event->payload['exception']['values'][0]['stacktrace']['frames'])->not->toBeEmpty();
});

test('gzip compressed envelopes are accepted', function () {
    $body = gzencode(sentryEnvelope($this->project, checkoutFailure()));

    postEnvelope($this->project, $body, headers: ['Content-Encoding' => 'gzip'])->assertOk();

    expect(Event::query()->count())->toBe(1);
});

test('the key can be sent as a query parameter', function () {
    $body = sentryEnvelope($this->project, checkoutFailure());

    $this->call('POST', "/api/{$this->project->id}/envelope/?sentry_key={$this->project->public_key}", [], [], [], [], $body)
        ->assertOk();

    expect(Event::query()->count())->toBe(1);
});

test('the same error twice groups into one issue', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure('Order 1 failed')))->assertOk();
    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure('Order 2 failed')))->assertOk();

    $issue = Issue::query()->sole();

    expect($issue->times_seen)->toBe(2)
        ->and($issue->events()->count())->toBe(2)
        ->and($issue->title)->toBe('RuntimeException: Order 2 failed');
});

test('different errors become different issues', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))->assertOk();
    postEnvelope($this->project, sentryEnvelope($this->project, new LogicException('Something else')))->assertOk();

    expect(Issue::query()->count())->toBe(2);
});

test('captured messages become issues titled by the message', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, 'Queue backlog is growing'))->assertOk();

    $issue = Issue::query()->sole();

    expect($issue->title)->toBe('Queue backlog is growing')
        ->and($issue->level)->toBe(Level::Error);
});

test('a resolved issue regresses when it happens again', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))->assertOk();
    $issue = Issue::query()->sole();
    $issue->resolve();

    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))->assertOk();

    expect($issue->fresh()->status)->toBe(IssueStatus::Unresolved)
        ->and($issue->fresh()->resolved_at)->toBeNull();
});

test('an ignored issue stays ignored', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))->assertOk();
    $issue = Issue::query()->sole();
    $issue->ignore();

    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))->assertOk();

    expect($issue->fresh()->status)->toBe(IssueStatus::Ignored)
        ->and($issue->fresh()->times_seen)->toBe(2);
});

test('a duplicate event id is stored once', function () {
    $body = sentryEnvelope($this->project, checkoutFailure());

    postEnvelope($this->project, $body)->assertOk();
    postEnvelope($this->project, $body)->assertOk();

    expect(Event::query()->count())->toBe(1)
        ->and(Issue::query()->sole()->times_seen)->toBe(1);
});

test('a wrong key is rejected', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()), key: str_repeat('0', 32))
        ->assertForbidden();

    expect(Event::query()->count())->toBe(0);
});

test('a key for another project is rejected', function () {
    $other = Project::factory()->create();

    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()), key: $other->public_key)
        ->assertForbidden();
});

test('an unknown project is rejected', function () {
    $this->call('POST', '/api/999999/envelope/', [], [], [], [
        'HTTP_X_SENTRY_AUTH' => 'Sentry sentry_key='.$this->project->public_key,
    ], "{}\n")->assertForbidden();
});

test('a malformed envelope is a bad request', function () {
    postEnvelope($this->project, "not an envelope\n")->assertBadRequest();
});

test('an unsupported content encoding is rejected', function () {
    postEnvelope($this->project, 'xx', headers: ['Content-Encoding' => 'zstd'])->assertStatus(415);
});

test('bodies over the size limit are rejected', function () {
    config(['vedette.ingest.max_compressed_bytes' => 100]);

    postEnvelope($this->project, str_repeat('a', 101))->assertStatus(413);
});

test('decompression stops at the decompressed size limit', function () {
    config(['vedette.ingest.max_decompressed_bytes' => 1000]);

    postEnvelope($this->project, gzencode(str_repeat('a', 5000)), headers: ['Content-Encoding' => 'gzip'])
        ->assertBadRequest();
});

test('envelopes without events are accepted and ignored', function () {
    $body = "{}\n".'{"type":"session"}'."\n".'{"status":"ok"}';

    postEnvelope($this->project, $body)->assertOk();

    expect(Event::query()->count())->toBe(0);
});

test('events are processed on the queue', function () {
    Queue::fake();

    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))->assertOk();

    Queue::assertPushed(ProcessEvent::class, fn (ProcessEvent $job) => $job->projectId === $this->project->id);
    expect(Event::query()->count())->toBe(0);
});

test('ingest is not rate limited by default', function () {
    for ($i = 0; $i < 30; $i++) {
        postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))->assertOk();
    }

    expect(Event::query()->count())->toBe(30);
});

test('ingest can be rate limited per project from settings', function () {
    app(Settings::class)->setMany(['ingest.rate_limit_per_minute' => 1]);

    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))->assertOk();

    postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()))
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');

    // The limit is per project: another project still gets through.
    $other = Project::factory()->create();
    postEnvelope($other, sentryEnvelope($other, checkoutFailure()))->assertOk();
});

test('the legacy store endpoint accepts a single event', function () {
    $payload = json_encode([
        'event_id' => str_repeat('a', 32),
        'level' => 'warning',
        'message' => 'Legacy client says hi',
        'platform' => 'php',
    ]);

    $this->call('POST', "/api/{$this->project->id}/store/", [], [], [], [
        'HTTP_X_SENTRY_AUTH' => 'Sentry sentry_key='.$this->project->public_key,
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk()->assertJson(['id' => str_repeat('a', 32)]);

    expect(Issue::query()->sole()->level)->toBe(Level::Warning);
});

test('ingest does not start a session or set cookies', function () {
    $response = postEnvelope($this->project, sentryEnvelope($this->project, checkoutFailure()));

    expect($response->headers->getCookies())->toBeEmpty();
});

test('an event sent without any id is given one, and the response matches what is stored', function () {
    $body = "{}\n".'{"type":"event"}'."\n".'{"message":"No id here"}';

    $id = postEnvelope($this->project, $body)->assertOk()->json('id');

    expect($id)->toMatch('/^[0-9a-f]{32}$/')
        ->and(Event::query()->sole()->event_id)->toBe($id);
});
