<?php

use App\Ingest\EventSummary;
use App\Ingest\Fingerprinter;

/**
 * @param  list<array<string, mixed>>  $frames
 * @return array<string, mixed>
 */
function exceptionPayload(string $type, string $value, array $frames): array
{
    return ['exception' => ['values' => [[
        'type' => $type,
        'value' => $value,
        'stacktrace' => ['frames' => $frames],
    ]]]];
}

function fingerprintOf(array $payload): string
{
    return (new Fingerprinter)->fingerprint(new EventSummary($payload));
}

$frames = [
    ['filename' => 'vendor/laravel/framework/src/Router.php', 'function' => 'Router::dispatch', 'lineno' => 10, 'in_app' => false],
    ['filename' => 'app/Http/Controllers/ShopController.php', 'function' => 'ShopController::show', 'lineno' => 42, 'in_app' => true],
];

test('the same exception at a different line or message groups together', function () use ($frames) {
    $moved = $frames;
    $moved[1]['lineno'] = 57;

    expect(fingerprintOf(exceptionPayload('RuntimeException', 'Order 12 missing', $frames)))
        ->toBe(fingerprintOf(exceptionPayload('RuntimeException', 'Order 99 missing', $moved)));
});

test('a different exception type or crash site splits the issue', function () use ($frames) {
    $other = $frames;
    $other[1]['function'] = 'ShopController::store';

    $base = fingerprintOf(exceptionPayload('RuntimeException', 'x', $frames));

    expect(fingerprintOf(exceptionPayload('LogicException', 'x', $frames)))->not->toBe($base)
        ->and(fingerprintOf(exceptionPayload('RuntimeException', 'x', $other)))->not->toBe($base);
});

test('vendor frames do not affect grouping when in-app frames exist', function () use ($frames) {
    $vendorChanged = $frames;
    $vendorChanged[0]['function'] = 'Pipeline::then';

    expect(fingerprintOf(exceptionPayload('RuntimeException', 'x', $frames)))
        ->toBe(fingerprintOf(exceptionPayload('RuntimeException', 'x', $vendorChanged)));
});

test('closure names are normalised', function () {
    $a = [['filename' => 'routes/web.php', 'function' => '{closure:/app/routes/web.php:12}', 'in_app' => true]];
    $b = [['filename' => 'routes/web.php', 'function' => '{closure:/app/routes/web.php:19}', 'in_app' => true]];

    expect(fingerprintOf(exceptionPayload('Error', 'x', $a)))
        ->toBe(fingerprintOf(exceptionPayload('Error', 'x', $b)));
});

test('nested closure names are normalised', function () {
    $a = [['filename' => 'routes/web.php', 'function' => 'Foo::{closure:{closure:/app/routes/web.php:4}:6}', 'in_app' => true]];
    $b = [['filename' => 'routes/web.php', 'function' => 'Foo::{closure:{closure:/app/routes/web.php:9}:15}', 'in_app' => true]];

    expect(fingerprintOf(exceptionPayload('Error', 'x', $a)))
        ->toBe(fingerprintOf(exceptionPayload('Error', 'x', $b)));
});

test('exceptions without frames group on their normalised message', function () {
    expect(fingerprintOf(exceptionPayload('Error', 'User 15 not found', [])))
        ->toBe(fingerprintOf(exceptionPayload('Error', 'User 16 not found', [])))
        ->not->toBe(fingerprintOf(exceptionPayload('Error', 'Cart 15 not found', [])));
});

test('message events group on the message template', function () {
    $first = ['logentry' => ['message' => 'Payment %s failed', 'formatted' => 'Payment 1 failed']];
    $second = ['logentry' => ['message' => 'Payment %s failed', 'formatted' => 'Payment 2 failed']];

    expect(fingerprintOf($first))->toBe(fingerprintOf($second));
});

test('a custom fingerprint overrides default grouping', function () use ($frames) {
    $custom = exceptionPayload('RuntimeException', 'x', $frames) + ['fingerprint' => ['checkout']];
    $otherType = exceptionPayload('LogicException', 'y', []) + ['fingerprint' => ['checkout']];

    expect(fingerprintOf($custom))->toBe(fingerprintOf($otherType))
        ->not->toBe(fingerprintOf(exceptionPayload('RuntimeException', 'x', $frames)));
});

test('{{ default }} in a custom fingerprint extends the default grouping', function () use ($frames) {
    $payload = exceptionPayload('RuntimeException', 'x', $frames);

    $tenantA = fingerprintOf($payload + ['fingerprint' => ['{{ default }}', 'tenant-a']]);
    $tenantB = fingerprintOf($payload + ['fingerprint' => ['{{ default }}', 'tenant-b']]);

    expect($tenantA)->not->toBe($tenantB)
        ->not->toBe(fingerprintOf($payload));
});

test('messages are normalised', function () {
    $normalised = (new Fingerprinter)->normaliseMessage(
        'User 42 (bob@example.com) hit "/cart" at 2026-01-15T10:00:00Z with id 9ec79c33-ec99-42ab-8353-589fcb2e04dc'
    );

    expect($normalised)->toBe('User <num> (<email>) hit "<value>" at <datetime> with id <uuid>');
});
