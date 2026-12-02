<?php

namespace App\Models;

use App\Enums\Level;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single error report received from an SDK. The raw event payload is kept
 * as sent; only the columns needed for listing and filtering are extracted.
 *
 * The payload is stored compressed, and is null once the event is past the
 * number of events per issue that keep their details, see EventDetailLimiter.
 *
 * @property array<string, mixed>|null $payload
 */
#[Fillable([
    'project_id', 'issue_id', 'event_id', 'level', 'environment', 'release',
    'platform', 'occurred_at', 'received_at', 'payload',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'level' => Level::class,
            'occurred_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
        ];
    }

    /**
     * Gzipped JSON, base64 encoded so it is stored the same way on every
     * database. Rows written before compression hold plain JSON and are
     * still read.
     *
     * @return Attribute<array<string, mixed>|null, array<string, mixed>|null>
     */
    protected function payload(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?array {
                if ($value === null || $value === '') {
                    return null;
                }

                $json = $value[0] === '{' || $value[0] === '[' ? $value : @gzdecode((string) base64_decode($value, true));
                $payload = is_string($json) ? json_decode($json, true) : null;

                return is_array($payload) ? $payload : null;
            },
            set: fn (?array $value): ?string => $value === null
                ? null
                : base64_encode((string) gzencode((string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 6)),
        )->shouldCache();
    }

    public function hasDetails(): bool
    {
        return $this->payload !== null;
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }
}
