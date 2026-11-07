<?php

namespace App\Ingest;

final readonly class EnvelopeItem
{
    /**
     * @param  array<string, mixed>  $headers
     */
    public function __construct(
        public array $headers,
        public string $payload,
    ) {}

    public function type(): ?string
    {
        $type = $this->headers['type'] ?? null;

        return is_string($type) ? $type : null;
    }

    /**
     * Decode a JSON payload. Returns null when the payload is not a JSON object.
     *
     * @return array<string, mixed>|null
     */
    public function json(): ?array
    {
        $decoded = json_decode($this->payload, true);

        return is_array($decoded) && ! array_is_list($decoded) ? $decoded : null;
    }
}
