<?php

namespace App\Support;

use App\Http\Controllers\IngestController;
use App\Jobs\ProcessEvent;
use Sentry\Event;
use Sentry\EventHint;
use Throwable;

/**
 * Sentry before_send hook for Vedette's own error reporting.
 *
 * Vedette reports its own errors to itself. If ingestion breaks, reporting
 * that failure would send another event into the broken pipeline, forever.
 * So anything raised by the ingest endpoint or the event processing job is
 * dropped here and only logged.
 */
class SentryEventFilter
{
    /**
     * Code that handles incoming events. Errors thrown from here are never reported.
     *
     * @var list<string>
     */
    protected const INGEST_PATHS = [
        'App\\Ingest\\',
        IngestController::class,
        ProcessEvent::class,
    ];

    public static function beforeSend(Event $event, ?EventHint $hint = null): ?Event
    {
        if (static::isIngestRequest()) {
            return null;
        }

        $exception = $hint?->exception;

        if ($exception !== null && static::thrownByIngest($exception)) {
            return null;
        }

        return $event;
    }

    protected static function isIngestRequest(): bool
    {
        if (! app()->bound('request')) {
            return false;
        }

        return request()->routeIs('ingest.*') || request()->is('api/*/envelope', 'api/*/store');
    }

    protected static function thrownByIngest(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            foreach ($current->getTrace() as $frame) {
                $class = $frame['class'] ?? '';

                foreach (self::INGEST_PATHS as $path) {
                    if (str_starts_with($class, $path)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
