<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ProjectResource;
use App\Models\Project;
use App\Support\ProjectLookup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProjectController extends Controller
{
    public function __construct(protected ProjectLookup $lookup) {}

    /**
     * GET /api/v1/projects?repository=&dsn=&per_page=
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'repository' => ['nullable', 'string', 'max:255'],
            'dsn' => ['nullable', 'string', 'max:512'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $projects = $this->lookup
            ->filter(
                $this->withAggregates(Project::query()),
                repository: $validated['repository'] ?? null,
                dsn: $validated['dsn'] ?? null,
            )
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? 25)
            ->withQueryString();

        return ProjectResource::collection($projects);
    }

    /**
     * GET /api/v1/projects/{project} where {project} is an id or public key
     * (a full DSN has slashes, so look it up with ?dsn= on the index instead).
     */
    public function show(string $project): ProjectResource
    {
        $found = $this->lookup->find($project) ?? abort(404, 'Project not found.');

        return new ProjectResource($this->withAggregates(Project::query())->findOrFail($found->id));
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    protected function withAggregates(Builder $query): Builder
    {
        return $query
            ->withCount([
                'issues',
                'issues as unresolved_issues_count' => fn (Builder $query) => $query->unresolved(),
            ])
            ->withMax('issues', 'last_seen');
    }
}
