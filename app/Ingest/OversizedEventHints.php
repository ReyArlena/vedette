<?php

namespace App\Ingest;

use Throwable;

/**
 * Best-effort details about an event that was too large to store, for the
 * "event dropped" email.
 *
 * The payload is never JSON decoded: decoding tens of megabytes could
 * exhaust memory, which is the very thing the size limit protects against.
 * Instead a few well-known keys are located with plain string searches and
 * read from small slices. Everything is optional, bounded and wrapped, so
 * this can never fail an ingest request; at worst it finds nothing.
 */
class OversizedEventHints
{
    /**
     * How much of the payload a single value lookup may look at.
     */
    protected const SLICE_BYTES = 4096;

    /**
     * Top-level scalar fields SDKs send, label => JSON key.
     *
     * @var array<string, string>
     */
    protected const FIELDS = [
        'Environment' => 'environment',
        'Release' => 'release',
        'Server' => 'server_name',
        'Transaction' => 'transaction',
        'Level' => 'level',
        'Platform' => 'platform',
    ];

    /**
     * @param  array<string, mixed>  $envelopeHeaders
     * @return array<string, string> label => value, only for what was found
     */
    public static function extract(string $payload, array $envelopeHeaders = []): array
    {
        try {
            return array_filter([
                'Event ID' => static::clean($envelopeHeaders['event_id'] ?? null) ?? static::value($payload, 'event_id'),
                'SDK' => static::sdk($payload, $envelopeHeaders),
                'Exception' => static::exception($payload),
                'Message' => static::value($payload, 'message') ?? static::value($payload, 'formatted'),
                'Request URL' => static::after($payload, '"request":', 'url'),
                ...array_map(fn (string $key): ?string => static::value($payload, $key), self::FIELDS),
            ], fn (?string $value): bool => $value !== null && $value !== '');
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $envelopeHeaders
     */
    protected static function sdk(string $payload, array $envelopeHeaders): ?string
    {
        $sdk = $envelopeHeaders['sdk'] ?? null;

        if (is_array($sdk)) {
            $name = static::clean($sdk['name'] ?? null);
            $version = static::clean($sdk['version'] ?? null);

            if ($name !== null) {
                return trim($name.' '.($version ?? ''));
            }
        }

        $name = static::after($payload, '"sdk":', 'name');
        $version = static::after($payload, '"sdk":', 'version');

        return $name === null ? null : trim($name.' '.($version ?? ''));
    }

    /**
     * The first exception's type and message, e.g. "RuntimeException: Boom".
     */
    protected static function exception(string $payload): ?string
    {
        $type = static::after($payload, '"exception":', 'type');

        if ($type === null) {
            return null;
        }

        $value = static::after($payload, '"exception":', 'value');

        return $value === null ? $type : "{$type}: {$value}";
    }

    /**
     * A string value for a key, searching only the start of the payload,
     * where SDKs put their top-level fields.
     */
    protected static function value(string $payload, string $key): ?string
    {
        return static::match(substr($payload, 0, self::SLICE_BYTES * 4), $key);
    }

    /**
     * A string value for a key shortly after a marker such as '"request":'.
     */
    protected static function after(string $payload, string $marker, string $key): ?string
    {
        $position = strpos($payload, $marker);

        if ($position === false) {
            return null;
        }

        return static::match(substr($payload, $position, self::SLICE_BYTES), $key);
    }

    protected static function match(string $slice, string $key): ?string
    {
        $pattern = '/"'.preg_quote($key, '/').'"\s*:\s*"((?:[^"\\\\]|\\\\.){0,400})"/';

        if (preg_match($pattern, $slice, $matches) !== 1) {
            return null;
        }

        $decoded = json_decode('"'.$matches[1].'"');

        return static::clean(is_string($decoded) ? $decoded : $matches[1]);
    }

    protected static function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, 300);
    }
}
