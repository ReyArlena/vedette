<?php

namespace App\Ingest;

/**
 * Decides which issue an event belongs to.
 *
 * Default grouping uses the exception chain types plus the in-app frames
 * (function and file, never line numbers, so small edits do not split an
 * issue). Events without a stack trace group on their normalised message.
 * A custom SDK "fingerprint" overrides this, with "{{ default }}" expanding
 * to the default components.
 */
class Fingerprinter
{
    public function fingerprint(EventSummary $event): string
    {
        $components = $this->defaultComponents($event);

        $custom = $event->payload['fingerprint'] ?? null;

        if (is_array($custom) && $custom !== []) {
            $components = collect($custom)
                ->filter(fn (mixed $part): bool => is_scalar($part))
                ->flatMap(fn (mixed $part): array => trim((string) $part) === '{{ default }}' || trim((string) $part) === '{{default}}'
                    ? $components
                    : ['custom:'.$part])
                ->values()
                ->all();
        }

        return hash('sha256', json_encode($components, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
    }

    /**
     * @return list<string>
     */
    public function defaultComponents(EventSummary $event): array
    {
        $exceptions = $event->exceptions();

        if ($exceptions !== []) {
            return $this->exceptionComponents($exceptions);
        }

        $message = $event->messageTemplate();

        if ($message !== null) {
            return ['message:'.$this->normaliseMessage($message)];
        }

        return ['title:'.$this->normaliseMessage($event->title())];
    }

    /**
     * @param  list<array<string, mixed>>  $exceptions
     * @return list<string>
     */
    protected function exceptionComponents(array $exceptions): array
    {
        $hasInAppFrames = collect($exceptions)
            ->flatMap(fn (array $exception): array => EventSummary::framesOf($exception))
            ->contains(fn (array $frame): bool => ($frame['in_app'] ?? false) === true);

        $components = [];

        foreach ($exceptions as $exception) {
            $type = is_string($exception['type'] ?? null) ? $exception['type'] : 'Error';
            $components[] = 'type:'.$type;

            $frames = collect(EventSummary::framesOf($exception))
                ->filter(fn (array $frame): bool => ! $hasInAppFrames || ($frame['in_app'] ?? false) === true)
                ->map(fn (array $frame): string => $this->frameComponent($frame))
                ->filter()
                ->values();

            if ($frames->isEmpty()) {
                $value = is_string($exception['value'] ?? null) ? $exception['value'] : '';
                $components[] = 'value:'.$this->normaliseMessage($value);

                continue;
            }

            foreach ($frames as $frame) {
                $components[] = 'frame:'.$frame;
            }
        }

        return $components;
    }

    /**
     * @param  array<string, mixed>  $frame
     */
    protected function frameComponent(array $frame): string
    {
        $function = $frame['function'] ?? $frame['module'] ?? '';
        $file = $frame['filename'] ?? $frame['module'] ?? '';

        $function = is_string($function) ? $this->normaliseFunction($function) : '';
        $file = is_string($file) ? $file : '';

        return trim("{$file}|{$function}", '|');
    }

    /**
     * Closures and anonymous classes carry file and line details in their
     * names; strip them so the frame stays stable across edits.
     */
    protected function normaliseFunction(string $function): string
    {
        // PHP 8.4+ names closures "{closure:file.php:12}" and nests them,
        // e.g. "{closure:{closure:file.php:4}:6}". Collapse innermost first
        // until no file or line details remain.
        do {
            $previous = $function;
            $function = preg_replace('/\{closure:(?:[^{}]|\{closure\})*\}/', '{closure}', $function) ?? $function;
        } while ($function !== $previous);

        return preg_replace('/class@anonymous[^\s:]*/', 'class@anonymous', $function) ?? $function;
    }

    /**
     * Replace variable parts of a message (ids, numbers, hashes, quoted
     * values) so the same error with different data groups together.
     */
    public function normaliseMessage(string $message): string
    {
        $patterns = [
            '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i' => '<uuid>',
            '/\b\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:?\d{2})?\b/' => '<datetime>',
            '/[\w.+-]+@[\w-]+\.[\w.-]+/' => '<email>',
            '/\b0x[0-9a-f]+\b/i' => '<hex>',
            '/\b[0-9a-f]{16,}\b/i' => '<hex>',
            '/"[^"]*"/' => '"<value>"',
            "/'[^']*'/" => "'<value>'",
            '/\b\d+(\.\d+)?\b/' => '<num>',
        ];

        $normalised = preg_replace(array_keys($patterns), array_values($patterns), $message) ?? $message;

        return trim(preg_replace('/\s+/', ' ', $normalised) ?? $normalised);
    }
}
