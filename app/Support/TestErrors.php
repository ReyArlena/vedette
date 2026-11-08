<?php

namespace App\Support;

use App\Jobs\FailingTestJob;
use DivisionByZeroError;
use InvalidArgumentException;
use RuntimeException;
use Sentry\Severity;
use Throwable;

use function Sentry\captureMessage;

/**
 * Sample errors for testing Vedette against itself (local only).
 */
class TestErrors
{
    /**
     * @var array<string, string>
     */
    public const TYPES = [
        'exception' => 'A RuntimeException',
        'nested' => 'An exception with a previous exception',
        'division' => 'A DivisionByZeroError',
        'type-error' => 'A TypeError from a bad argument',
        'message' => 'A captured warning message (no exception)',
        'job' => 'A queued job that fails on Horizon',
    ];

    /**
     * Raise the given test error. Message and job types report without
     * throwing; the rest throw for the exception handler to report.
     *
     * @throws Throwable
     */
    public static function trigger(string $type): void
    {
        match ($type) {
            'exception' => throw new RuntimeException('Vedette test exception'),
            'nested' => throw new RuntimeException(
                'Checkout failed',
                previous: new InvalidArgumentException('Card number is invalid'),
            ),
            'division' => static::divide(1, 0),
            'type-error' => static::expectsInteger('not a number'),
            'message' => captureMessage('Vedette test message', Severity::warning()),
            'job' => FailingTestJob::dispatch(),
            default => throw new InvalidArgumentException("Unknown test error type [{$type}]."),
        };
    }

    protected static function divide(int $dividend, int $divisor): int
    {
        if ($divisor === 0) {
            throw new DivisionByZeroError('Division by zero');
        }

        return intdiv($dividend, $divisor);
    }

    protected static function expectsInteger(mixed $value): int
    {
        return (fn (int $number): int => $number * 2)($value);
    }
}
