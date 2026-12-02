<?php

namespace App\Support;

use App\Ingest\EventSummary;
use App\Models\Event;
use Carbon\CarbonImmutable;

/**
 * Shapes a raw Sentry event payload for the issue page. Everything returned
 * is plain scalars and arrays, so the Blade view never digs into raw JSON.
 */
class EventPresenter
{
    protected EventSummary $summary;

    public function __construct(public Event $event)
    {
        $this->summary = new EventSummary($event->payload ?? []);
    }

    /**
     * Exceptions with the primary one first, each with its frames ordered
     * crash site first (most recent call first).
     *
     * @return list<array{type: string, value: string, handled: bool|null, mechanism: string|null, frames: list<array<string, mixed>>, has_in_app: bool}>
     */
    public function exceptions(): array
    {
        return collect($this->summary->exceptions())
            ->reverse()
            ->values()
            ->map(function (array $exception): array {
                $frames = collect(EventSummary::framesOf($exception))
                    ->reverse()
                    ->values()
                    ->map(fn (array $frame): array => $this->frame($frame))
                    ->all();

                $mechanism = $exception['mechanism'] ?? [];

                return [
                    'type' => $this->text($exception['type'] ?? null) ?? 'Error',
                    'value' => $this->text($exception['value'] ?? null) ?? '',
                    'handled' => is_array($mechanism) && is_bool($mechanism['handled'] ?? null) ? $mechanism['handled'] : null,
                    'mechanism' => is_array($mechanism) ? $this->text($mechanism['type'] ?? null) : null,
                    'frames' => $frames,
                    'has_in_app' => collect($frames)->contains('in_app', true),
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $frame
     * @return array{file: string|null, function: string|null, line: int|null, in_app: bool, context: list<array{line: int|null, code: string, current: bool}>, vars: array<string, string>}
     */
    protected function frame(array $frame): array
    {
        $line = is_int($frame['lineno'] ?? null) ? $frame['lineno'] : null;
        $pre = array_values(array_filter((array) ($frame['pre_context'] ?? []), 'is_string'));
        $post = array_values(array_filter((array) ($frame['post_context'] ?? []), 'is_string'));
        $current = $this->text($frame['context_line'] ?? null, trim: false);

        $context = [];

        foreach ($pre as $index => $code) {
            $context[] = ['line' => $line === null ? null : $line - count($pre) + $index, 'code' => $code, 'current' => false];
        }

        if ($current !== null) {
            $context[] = ['line' => $line, 'code' => $current, 'current' => true];
        }

        foreach ($post as $index => $code) {
            $context[] = ['line' => $line === null ? null : $line + $index + 1, 'code' => $code, 'current' => false];
        }

        $vars = is_array($frame['vars'] ?? null) ? $this->flatten($frame['vars']) : [];

        return [
            'file' => $this->text($frame['filename'] ?? $frame['abs_path'] ?? $frame['module'] ?? null),
            'function' => $this->text($frame['function'] ?? null),
            'line' => $line,
            'in_app' => ($frame['in_app'] ?? false) === true,
            'context' => $context,
            'vars' => $vars,
        ];
    }

    public function message(): ?string
    {
        return $this->summary->message();
    }

    /**
     * @return list<array{time: string|null, category: string|null, level: string, message: string|null, data: array<string, string>}>
     */
    public function breadcrumbs(): array
    {
        $breadcrumbs = $this->event->payload['breadcrumbs'] ?? [];
        $values = is_array($breadcrumbs) && ! array_is_list($breadcrumbs) ? ($breadcrumbs['values'] ?? []) : $breadcrumbs;

        return collect(is_array($values) ? $values : [])
            ->filter(fn (mixed $crumb): bool => is_array($crumb))
            ->map(fn (array $crumb): array => [
                'time' => $this->time($crumb['timestamp'] ?? null)?->format('H:i:s.v'),
                'category' => $this->text($crumb['category'] ?? $crumb['type'] ?? null),
                'level' => $this->text($crumb['level'] ?? null) ?? 'info',
                'message' => $this->text($crumb['message'] ?? null),
                'data' => is_array($crumb['data'] ?? null) ? $this->flatten($crumb['data']) : [],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{method: string|null, url: string|null, query: array<string, string>, headers: array<string, string>, data: array<string, string>}|null
     */
    public function request(): ?array
    {
        $request = $this->event->payload['request'] ?? null;

        if (! is_array($request) || $request === []) {
            return null;
        }

        $query = $request['query_string'] ?? [];

        if (is_string($query)) {
            parse_str($query, $query);
        }

        return [
            'method' => $this->text($request['method'] ?? null),
            'url' => $this->text($request['url'] ?? null),
            'query' => is_array($query) ? $this->flatten($this->pairsToMap($query)) : [],
            'headers' => is_array($request['headers'] ?? null) ? $this->flatten($this->pairsToMap($request['headers'])) : [],
            'data' => is_array($request['data'] ?? null) ? $this->flatten($request['data']) : [],
        ];
    }

    /**
     * Tags arrive either as an object or as a list of [key, value] pairs.
     *
     * @return array<string, string>
     */
    public function tags(): array
    {
        $tags = $this->event->payload['tags'] ?? [];

        if (! is_array($tags)) {
            return [];
        }

        $tags = $this->pairsToMap($tags);

        $tags = array_filter([
            'environment' => $this->event->environment,
            'release' => $this->event->release,
            'server_name' => $this->text($this->event->payload['server_name'] ?? null),
            'logger' => $this->text($this->event->payload['logger'] ?? null),
        ]) + $tags;

        return $this->flatten($tags);
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function contexts(): array
    {
        $contexts = $this->event->payload['contexts'] ?? [];

        if (! is_array($contexts)) {
            return [];
        }

        $user = $this->event->payload['user'] ?? null;

        if (is_array($user) && $user !== []) {
            $contexts = ['user' => $user] + $contexts;
        }

        return collect($contexts)
            ->filter(fn (mixed $context): bool => is_array($context) && $context !== [])
            ->map(fn (array $context): array => $this->flatten($context))
            ->all();
    }

    /**
     * The request URL when it is safe to link to. The payload comes from the
     * SDK, so anything other than http(s) (e.g. "javascript:") is not linked.
     */
    public function linkableRequestUrl(): ?string
    {
        $url = $this->request()['url'] ?? null;

        return is_string($url) && preg_match('#^https?://#i', $url) ? $url : null;
    }

    /**
     * The route, command or job the SDK recorded the event under.
     */
    public function transaction(): ?string
    {
        return $this->text($this->event->payload['transaction'] ?? null);
    }

    public function rawJson(): string
    {
        return json_encode($this->event->payload ?? (object) [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
    }

    /**
     * False once the event is past the per issue limit and only its summary
     * (time, level, environment, release) is left.
     */
    public function hasDetails(): bool
    {
        return $this->event->hasDetails();
    }

    /**
     * Some SDKs send tags, headers and query strings as a list of
     * [key, value] pairs rather than an object; turn those into a map.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    protected function pairsToMap(array $values): array
    {
        if ($values === [] || ! array_is_list($values)) {
            return $values;
        }

        $isPair = fn (mixed $pair): bool => is_array($pair)
            && array_is_list($pair)
            && count($pair) === 2
            && (is_string($pair[0]) || is_int($pair[0]));

        if (! collect($values)->every($isPair)) {
            return $values;
        }

        return collect($values)->mapWithKeys(fn (array $pair): array => [(string) $pair[0] => $pair[1]])->all();
    }

    /**
     * Flatten nested values to "a.b" => "string" pairs for key/value lists.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, string>
     */
    protected function flatten(array $values, string $prefix = ''): array
    {
        $flat = [];

        foreach ($values as $key => $value) {
            $name = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

            if (is_array($value) && $value !== [] && ! array_is_list($value) && substr_count($name, '.') < 2) {
                $flat += $this->flatten($value, $name);

                continue;
            }

            $flat[$name] = match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => 'null',
                is_scalar($value) => (string) $value,
                default => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '',
            };
        }

        return $flat;
    }

    protected function text(mixed $value, bool $trim = true): ?string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        $value = (string) $value;

        return ($trim ? trim($value) : $value) === '' ? null : $value;
    }

    protected function time(mixed $timestamp): ?CarbonImmutable
    {
        return (new EventSummary(['timestamp' => $timestamp]))->occurredAt();
    }
}
