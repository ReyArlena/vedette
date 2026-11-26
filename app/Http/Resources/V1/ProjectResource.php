<?php

namespace App\Http\Resources\V1;

use App\Filament\Resources\Projects\ProjectResource as ProjectPage;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'platform' => $this->platform,
            'repository' => $this->repository,
            'dsn' => $this->dsn(),
            'allowed_origins' => $this->allowedOrigins(),
            'domains' => $this->domains(),
            'unresolved_issues_count' => $this->aggregate('unresolved_issues_count', fn (mixed $value): int => (int) $value),
            'issues_count' => $this->aggregate('issues_count', fn (mixed $value): int => (int) $value),
            'last_event_at' => $this->aggregate('issues_max_last_seen', fn (mixed $value): ?string => $value === null ? null : (string) $value),
            'links' => [
                'panel' => ProjectPage::getUrl('view', ['record' => $this->resource], panel: 'admin'),
                'issues' => route('api.v1.projects.issues', $this->id),
            ],
        ];
    }

    /**
     * An aggregate column (withCount/withMax) when the query selected it.
     */
    protected function aggregate(string $attribute, callable $cast): mixed
    {
        return $this->when(
            array_key_exists($attribute, $this->resource->getAttributes()),
            fn () => $cast($this->resource->getAttribute($attribute)),
        );
    }
}
