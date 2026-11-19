<?php

use App\Ingest\EnvelopeParser;
use App\Support\SentryEventFilter;
use Illuminate\Http\Request;
use Sentry\Event;
use Sentry\EventHint;

function ingestFailure(): Throwable
{
    try {
        (new EnvelopeParser)->parse('not an envelope');
    } catch (Throwable $exception) {
        return $exception;
    }

    throw new LogicException('Expected the parser to throw.');
}

function filterEvent(?Throwable $exception = null): ?Event
{
    $hint = $exception ? EventHint::fromArray(['exception' => $exception]) : null;

    return SentryEventFilter::beforeSend(Event::createEvent(), $hint);
}

test('ordinary errors are reported', function () {
    expect(filterEvent(new RuntimeException('Boom')))->toBeInstanceOf(Event::class)
        ->and(filterEvent())->toBeInstanceOf(Event::class);
});

test('errors thrown by ingest code are dropped', function () {
    expect(filterEvent(ingestFailure()))->toBeNull();
});

test('errors caused by ingest code are dropped', function () {
    $wrapped = new RuntimeException('Wrapped', previous: ingestFailure());

    expect(filterEvent($wrapped))->toBeNull();
});

test('anything reported during an ingest request is dropped', function () {
    app()->instance('request', Request::create('/api/1/envelope/', 'POST'));

    expect(filterEvent(new RuntimeException('Boom')))->toBeNull();
});

test('the test suite never reports errors to a real vedette or sentry', function () {
    expect(config('sentry.dsn'))->toBeEmpty();
});
