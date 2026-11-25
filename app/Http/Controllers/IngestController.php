<?php

namespace App\Http\Controllers;

use App\Http\Middleware\IngestCors;
use App\Ingest\Envelope;
use App\Ingest\EnvelopeItem;
use App\Ingest\EnvelopeParser;
use App\Ingest\InvalidEnvelopeException;
use App\Ingest\OversizedEventHints;
use App\Jobs\ProcessEvent;
use App\Jobs\ReportDroppedEvent;
use App\Models\Project;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sentry compatible ingest endpoints. These run without sessions, cookies
 * or CSRF, do only cheap checks, and hand each event to the queue.
 */
class IngestController extends Controller
{
    public function __construct(
        protected EnvelopeParser $parser,
        protected Settings $settings,
    ) {}

    /**
     * POST /api/{project}/envelope/
     */
    public function envelope(Request $request, string $project): JsonResponse
    {
        $body = $this->decodedBody($request);

        if ($body instanceof JsonResponse) {
            return $body;
        }

        try {
            $envelope = $this->parser->parse($body);
        } catch (InvalidEnvelopeException $exception) {
            return $this->error($exception->getMessage(), 400);
        }

        $model = $this->authenticate($request, $project, $this->keyFromEnvelope($envelope));

        if ($model instanceof JsonResponse) {
            return $model;
        }

        $events = array_merge($envelope->itemsOfType('event'), $envelope->itemsOfType('error'));

        if ($events === []) {
            // Sessions, transactions, client reports and so on are accepted
            // but not stored yet, so SDKs do not retry or back off.
            return response()->json(['id' => $envelope->eventId()]);
        }

        $events = $this->withoutOversized($model, $events, $envelope->headers);

        if ($events === []) {
            return $this->error('The event is larger than the maximum event size and was dropped.', 413);
        }

        if ($limited = $this->rateLimit($model, count($events))) {
            return $limited;
        }

        $responseId = null;

        foreach ($events as $item) {
            // An envelope holds at most one event, so the header id is its
            // id. SDKs that send neither get one here, so the response and
            // the stored event agree.
            $eventId = $envelope->eventId() ?? $this->eventIdOf($item->json()) ?? str_replace('-', '', (string) Str::uuid());

            ProcessEvent::dispatch($model->id, $item->payload, $eventId);

            $responseId ??= $eventId;
        }

        return response()->json(['id' => $responseId]);
    }

    /**
     * OPTIONS on either endpoint: a browser's CORS preflight. The IngestCors
     * middleware answers it before this is reached.
     */
    public function preflight(): Response
    {
        return response()->noContent();
    }

    /**
     * POST /api/{project}/store/ (legacy single event endpoint)
     */
    public function store(Request $request, string $project): JsonResponse
    {
        $body = $this->decodedBody($request);

        if ($body instanceof JsonResponse) {
            return $body;
        }

        $model = $this->authenticate($request, $project);

        if ($model instanceof JsonResponse) {
            return $model;
        }

        if ($this->withoutOversized($model, [new EnvelopeItem(['type' => 'event'], $body)]) === []) {
            return $this->error('The event is larger than the maximum event size and was dropped.', 413);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload) || array_is_list($payload)) {
            return $this->error('The body must be a JSON event object.', 400);
        }

        if ($limited = $this->rateLimit($model, 1)) {
            return $limited;
        }

        $eventId = $this->eventIdOf($payload) ?? str_replace('-', '', (string) Str::uuid());

        ProcessEvent::dispatch($model->id, $body, $eventId);

        return response()->json(['id' => $eventId]);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    protected function eventIdOf(?array $payload): ?string
    {
        $eventId = $payload['event_id'] ?? null;

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    /**
     * Drop events over the maximum event size and queue a notice for each.
     * The payload is only measured and scanned for a few details here; it is
     * never decoded.
     *
     * @param  list<EnvelopeItem>  $events
     * @param  array<string, mixed>  $envelopeHeaders
     * @return list<EnvelopeItem>
     */
    protected function withoutOversized(Project $project, array $events, array $envelopeHeaders = []): array
    {
        $limit = $this->settings->ingestMaxEventBytes();

        if ($limit === 0) {
            return $events;
        }

        $kept = [];

        foreach ($events as $item) {
            $bytes = strlen($item->payload);

            if ($bytes <= $limit) {
                $kept[] = $item;

                continue;
            }

            ReportDroppedEvent::dispatch(
                $project->id,
                $bytes,
                $limit,
                OversizedEventHints::extract($item->payload, $envelopeHeaders),
            );
        }

        return $kept;
    }

    protected function authenticate(Request $request, string $projectId, ?string $envelopeKey = null): Project|JsonResponse
    {
        $key = $this->keyFromHeader($request) ?? $request->query('sentry_key') ?? $envelopeKey;

        // The IngestCors middleware has usually loaded the project already.
        $project = $request->attributes->has(IngestCors::PROJECT)
            ? $request->attributes->get(IngestCors::PROJECT)
            : (ctype_digit($projectId) ? Project::query()->find((int) $projectId) : null);

        if (! is_string($key) || $project === null || ! hash_equals($project->public_key, $key)) {
            return $this->error('Invalid project or key.', 403);
        }

        return $project;
    }

    /**
     * Read sentry_key from "X-Sentry-Auth: Sentry sentry_key=..., sentry_version=7".
     */
    protected function keyFromHeader(Request $request): ?string
    {
        $header = $request->header('X-Sentry-Auth') ?? $request->header('Authorization');

        if (is_string($header) && preg_match('/sentry_key=([^,\s]+)/', $header, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Browser SDKs that tunnel through a proxy put the DSN in the envelope header.
     */
    protected function keyFromEnvelope(Envelope $envelope): ?string
    {
        $dsn = $envelope->headers['dsn'] ?? null;

        if (! is_string($dsn)) {
            return null;
        }

        $user = parse_url($dsn, PHP_URL_USER);

        return is_string($user) && $user !== '' ? $user : null;
    }

    protected function decodedBody(Request $request): string|JsonResponse
    {
        $raw = $request->getContent();

        if (strlen($raw) > config('vedette.ingest.max_compressed_bytes')) {
            return $this->error('Body too large.', 413);
        }

        $encoding = Str::lower(trim((string) $request->header('Content-Encoding')));
        $limit = (int) config('vedette.ingest.max_decompressed_bytes');

        $decoded = match ($encoding) {
            '', 'identity' => $raw,
            'gzip', 'x-gzip' => @gzdecode($raw, $limit),
            'deflate' => @gzuncompress($raw, $limit) ?: @gzinflate($raw, $limit),
            default => null,
        };

        if ($decoded === null) {
            return $this->error("Unsupported content encoding [{$encoding}].", 415);
        }

        if ($decoded === false) {
            return $this->error('The body could not be decompressed, or is too large once decompressed.', 400);
        }

        if (strlen($decoded) > $limit) {
            return $this->error('Body too large.', 413);
        }

        return $decoded;
    }

    protected function rateLimit(Project $project, int $events): ?JsonResponse
    {
        $perMinute = $this->settings->ingestRateLimitPerMinute();

        // 0 means unlimited (the default).
        if ($perMinute === 0) {
            return null;
        }

        $key = 'ingest:project:'.$project->id;

        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            $retryAfter = RateLimiter::availableIn($key);

            return $this->error('Rate limit exceeded.', 429)->withHeaders([
                'Retry-After' => $retryAfter,
                'X-Sentry-Rate-Limits' => "{$retryAfter}::project",
            ]);
        }

        RateLimiter::increment($key, 60, $events);

        return null;
    }

    protected function error(string $message, int $status): JsonResponse
    {
        return response()->json(['detail' => $message], $status);
    }
}
