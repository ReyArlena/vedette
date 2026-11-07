<?php

use App\Ingest\EnvelopeParser;
use App\Ingest\InvalidEnvelopeException;

test('it parses the header and newline delimited items', function () {
    $body = implode("\n", [
        '{"event_id":"9ec79c33ec9942ab8353589fcb2e04dc","dsn":"https://key@vedette.test/1"}',
        '{"type":"event","content_type":"application/json"}',
        '{"message":"hello"}',
        '{"type":"session"}',
        '{"status":"ok"}',
    ]);

    $envelope = (new EnvelopeParser)->parse($body);

    expect($envelope->eventId())->toBe('9ec79c33ec9942ab8353589fcb2e04dc')
        ->and($envelope->items)->toHaveCount(2)
        ->and($envelope->items[0]->type())->toBe('event')
        ->and($envelope->items[0]->json())->toBe(['message' => 'hello'])
        ->and($envelope->itemsOfType('session'))->toHaveCount(1);
});

test('length prefixed payloads may contain newlines', function () {
    $attachment = "line one\nline two";

    $body = '{}'."\n"
        .'{"type":"attachment","length":'.strlen($attachment).'}'."\n"
        .$attachment."\n"
        .'{"type":"event"}'."\n"
        .'{"message":"after"}'."\n";

    $envelope = (new EnvelopeParser)->parse($body);

    expect($envelope->items)->toHaveCount(2)
        ->and($envelope->items[0]->payload)->toBe($attachment)
        ->and($envelope->items[1]->json())->toBe(['message' => 'after']);
});

test('a trailing newline and an empty envelope header are fine', function () {
    $envelope = (new EnvelopeParser)->parse("{}\n{\"type\":\"event\"}\n{}\n");

    expect($envelope->headers)->toBe([])
        ->and($envelope->items)->toHaveCount(1)
        ->and($envelope->eventId())->toBeNull();
});

test('it rejects an invalid envelope header', function () {
    (new EnvelopeParser)->parse("not json\n{\"type\":\"event\"}\n{}");
})->throws(InvalidEnvelopeException::class);

test('it rejects an item length that runs past the body', function () {
    (new EnvelopeParser)->parse("{}\n{\"type\":\"attachment\",\"length\":500}\nshort");
})->throws(InvalidEnvelopeException::class);
