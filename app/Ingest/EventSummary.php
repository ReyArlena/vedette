<?php

namespace App\Ingest;

use App\Enums\Level;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Reads the fields Vedette indexes and displays out of a raw Sentry event
 * payload. The payload itself is stored untouched.
 */
final readonly class EventSummary
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public array $payload) {}

    public function eventId(): string
    {
        $eventId = $this->payload['event_id'] ?? null;

        if (is_string($eventId) && preg_match('/^[0-9a-f]{32}$/i', str_replace('-', '', $eventId))) {
            return strtolower(str_replace('-', '', $eventId));
        }

        return str_replace('-', '', (string) Str::uuid());
    }

    public function level(): Level
    {
        return Level::fromSdk($this->string('level'));
    }

    public function environment(): ?string
    {
        return $this->limited($this->string('environment'), 64);
    }

    public function release(): ?string
    {
        return $this->limited($this->string('release'), 255);
    }

    public function platform(): ?string
    {
        return $this->limited($this->string('platform'), 32);
    }

    public function occurredAt(): ?CarbonImmutable
    {
        $timestamp = $this->payload['timestamp'] ?? null;

        try {
            $time = match (true) {
                is_int($timestamp), is_float($timestamp) => CarbonImmutable::createFromTimestampUTC($timestamp),
                is_string($timestamp) && is_numeric($timestamp) => CarbonImmutable::createFromTimestampUTC((float) $timestamp),
                is_string($timestamp) && $timestamp !== '' => CarbonImmutable::parse($timestamp)->utc(),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }

        // SDK clocks can be wrong or the value garbage; keep only dates a
        // database datetime column can hold.
        return $time !== null && $time->year >= 1970 && $time->year <= 9999 ? $time : null;
    }

    /**
     * The exception values, oldest cause first and the primary exception last.
     *
     * @return list<array<string, mixed>>
     */
    public function exceptions(): array
    {
        $exception = $this->payload['exception'] ?? null;
        $values = is_array($exception) && array_is_list($exception) ? $exception : ($exception['values'] ?? []);

        return is_array($values) ? array_values(array_filter($values, 'is_array')) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function primaryException(): ?array
    {
        $exceptions = $this->exceptions();

        return $exceptions === [] ? null : $exceptions[array_key_last($exceptions)];
    }

    /**
     * Frames of an exception, outermost call first and the crash site last.
     *
     * @param  array<string, mixed>  $exception
     * @return list<array<string, mixed>>
     */
    public static function framesOf(array $exception): array
    {
        $frames = $exception['stacktrace']['frames'] ?? [];

        return is_array($frames) ? array_values(array_filter($frames, 'is_array')) : [];
    }

    /**
     * The formatted log message, if this event carries one.
     */
    public function message(): ?string
    {
        $logentry = $this->payload['logentry'] ?? $this->payload['message'] ?? null;

        if (is_string($logentry)) {
            return $logentry;
        }

        if (is_array($logentry)) {
            $message = $logentry['formatted'] ?? $logentry['message'] ?? null;

            return is_string($message) ? $message : null;
        }

        return null;
    }

    /**
     * The unformatted message template (e.g. "User %s not found"), which
     * groups better than the formatted message.
     */
    public function messageTemplate(): ?string
    {
        $logentry = $this->payload['logentry'] ?? $this->payload['message'] ?? null;

        if (is_array($logentry) && is_string($logentry['message'] ?? null)) {
            return $logentry['message'];
        }

        return $this->message();
    }

    public function title(): string
    {
        $exception = $this->primaryException();

        if ($exception !== null) {
            $type = is_string($exception['type'] ?? null) ? $exception['type'] : 'Error';
            $value = is_string($exception['value'] ?? null) ? trim($exception['value']) : '';

            $title = $value === '' ? $type : "{$type}: {$value}";
        } else {
            $title = $this->message() ?? '';
        }

        $title = trim(preg_replace('/\s+/', ' ', $title) ?? $title);

        if ($title === '') {
            return '<unlabeled event>';
        }

        // Str::limit measures display width, so cap the character count too.
        return mb_substr(Str::limit($title, 497), 0, 500);
    }

    /**
     * Where the event happened: the route or task, else the crash site frame.
     */
    public function culprit(): ?string
    {
        $culprit = $this->string('culprit') ?? $this->string('transaction');

        if ($culprit === null) {
            $frame = $this->crashFrame();

            if ($frame !== null) {
                $file = $frame['filename'] ?? $frame['abs_path'] ?? null;
                $function = $frame['function'] ?? null;

                $culprit = match (true) {
                    is_string($file) && is_string($function) => "{$file} in {$function}",
                    is_string($file) => $file,
                    is_string($function) => $function,
                    default => null,
                };
            }
        }

        return $this->limited($culprit, 500);
    }

    /**
     * The last in-app frame of the primary exception, else its last frame.
     *
     * @return array<string, mixed>|null
     */
    public function crashFrame(): ?array
    {
        $exception = $this->primaryException();

        if ($exception === null) {
            return null;
        }

        $frames = self::framesOf($exception);
        $inApp = array_values(array_filter($frames, fn (array $frame): bool => ($frame['in_app'] ?? false) === true));

        $candidates = $inApp !== [] ? $inApp : $frames;

        return $candidates === [] ? null : $candidates[array_key_last($candidates)];
    }

    protected function string(string $key): ?string
    {
        $value = $this->payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    protected function limited(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
