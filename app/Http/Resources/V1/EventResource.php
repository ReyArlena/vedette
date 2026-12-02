<?php

namespace App\Http\Resources\V1;

use App\Models\Event;
use App\Support\EventPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An event. Listings get a summary; detail adds the exception chain, frames
 * with source context, request, breadcrumbs, tags and contexts.
 *
 * Query options on detail: frames=all includes vendor frames (default is
 * app frames only), raw=1 adds the untouched SDK payload. details_stored is
 * false for an event past the per issue limit, whose detail fields are empty.
 *
 * @mixin Event
 */
class EventResource extends JsonResource
{
    protected bool $detailed = true;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'issue_id' => $this->issue_id,
            'level' => $this->level->value,
            'environment' => $this->environment,
            'release' => $this->release,
            'platform' => $this->platform,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'received_at' => $this->received_at->toIso8601String(),
            'links' => ['self' => route('api.v1.events.show', $this->id)],
        ];

        if (! $this->detailed) {
            return $summary;
        }

        $presenter = new EventPresenter($this->resource);
        $allFrames = $request->query('frames') === 'all';

        return $summary + [
            'details_stored' => $presenter->hasDetails(),
            'message' => $presenter->message(),
            'transaction' => $presenter->transaction(),
            'request' => $presenter->request(),
            'exceptions' => array_map(fn (array $exception): array => [
                ...$exception,
                'frames' => array_values(array_filter(
                    $exception['frames'],
                    fn (array $frame): bool => $allFrames || $frame['in_app'] || ! $exception['has_in_app'],
                )),
            ], $presenter->exceptions()),
            'breadcrumbs' => array_slice($presenter->breadcrumbs(), -30),
            'tags' => $presenter->tags(),
            'contexts' => $presenter->contexts(),
            'payload' => $this->when($request->boolean('raw'), fn () => $this->payload),
        ];
    }
}
