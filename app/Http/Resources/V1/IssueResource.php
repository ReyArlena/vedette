<?php

namespace App\Http\Resources\V1;

use App\Filament\Resources\Issues\IssueResource as IssuePage;
use App\Models\Issue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Issue
 */
class IssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'culprit' => $this->culprit,
            'level' => $this->level->value,
            'status' => $this->status->value,
            'times_seen' => $this->times_seen,
            'first_seen' => $this->first_seen?->toIso8601String(),
            'last_seen' => $this->last_seen?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'last_release' => $this->last_release,
            'project' => $this->whenLoaded('project', fn () => [
                'id' => $this->project->id,
                'name' => $this->project->name,
                'repository' => $this->project->repository,
            ]),
            'latest_event' => $this->whenLoaded(
                'latestEvent',
                fn () => $this->latestEvent ? new EventResource($this->latestEvent) : null,
            ),
            'links' => [
                'panel' => IssuePage::getUrl('view', ['record' => $this->resource], panel: 'admin'),
                'self' => route('api.v1.issues.show', $this->id),
                'events' => route('api.v1.issues.events', $this->id),
            ],
        ];
    }
}
