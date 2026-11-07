<?php

namespace App\Ingest;

/**
 * A parsed Sentry envelope: one header followed by any number of items.
 *
 * @see https://develop.sentry.dev/
 */
final readonly class Envelope
{
    /**
     * @param  array<string, mixed>  $headers
     * @param  list<EnvelopeItem>  $items
     */
    public function __construct(
        public array $headers,
        public array $items,
    ) {}

    public function eventId(): ?string
    {
        $eventId = $this->headers['event_id'] ?? null;

        return is_string($eventId) ? $eventId : null;
    }

    /**
     * @return list<EnvelopeItem>
     */
    public function itemsOfType(string $type): array
    {
        return array_values(array_filter(
            $this->items,
            fn (EnvelopeItem $item): bool => $item->type() === $type,
        ));
    }
}
