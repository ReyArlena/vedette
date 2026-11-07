<?php

namespace App\Models;

use App\Enums\Level;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single error report received from an SDK. The raw event payload is kept
 * as sent; only the columns needed for listing and filtering are extracted.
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
            'payload' => 'array',
        ];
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
