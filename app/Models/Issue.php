<?php

namespace App\Models;

use App\Enums\IssueStatus;
use App\Enums\Level;
use Database\Factories\IssueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A group of events that share a fingerprint.
 */
#[Fillable([
    'project_id', 'fingerprint', 'title', 'culprit', 'level', 'status',
    'times_seen', 'first_seen', 'last_seen', 'last_release', 'resolved_at', 'last_alerted_at',
])]
class Issue extends Model
{
    /** @use HasFactory<IssueFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'unresolved',
        'level' => 'error',
        'times_seen' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => IssueStatus::class,
            'level' => Level::class,
            'times_seen' => 'integer',
            'first_seen' => 'datetime',
            'last_seen' => 'datetime',
            'resolved_at' => 'datetime',
            'last_alerted_at' => 'datetime',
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
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * @return HasOne<Event, $this>
     */
    public function latestEvent(): HasOne
    {
        return $this->hasOne(Event::class)->latestOfMany('received_at');
    }

    public function resolve(): void
    {
        $this->update(['status' => IssueStatus::Resolved, 'resolved_at' => now()]);
    }

    public function ignore(): void
    {
        $this->update(['status' => IssueStatus::Ignored, 'resolved_at' => null]);
    }

    public function unresolve(): void
    {
        $this->update(['status' => IssueStatus::Unresolved, 'resolved_at' => null]);
    }

    /**
     * @param  Builder<Issue>  $query
     */
    public function scopeUnresolved(Builder $query): void
    {
        $query->where('status', IssueStatus::Unresolved);
    }
}
