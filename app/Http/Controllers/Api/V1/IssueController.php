<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\EventSummaryResource;
use App\Http\Resources\V1\IssueResource;
use App\Models\Issue;
use App\Support\ProjectLookup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class IssueController extends Controller
{
    /**
     * Sort options; a leading "-" means descending.
     *
     * @var list<string>
     */
    protected const SORTS = ['last_seen', '-last_seen', 'first_seen', '-first_seen', 'times_seen', '-times_seen'];

    public function __construct(protected ProjectLookup $lookup) {}

    /**
     * GET /api/v1/issues?project=&status=&level=&search=&sort=&per_page=
     * GET /api/v1/projects/{project}/issues (same filters)
     *
     * project is an id, DSN or public key. Defaults to unresolved issues,
     * most recently seen first.
     */
    public function index(Request $request, ?string $project = null): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['all', ...array_column(IssueStatus::cases(), 'value')])],
            'level' => ['nullable', Rule::enum(Level::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $projectKey = $project ?? ($validated['project'] ?? null);
        $projectModel = $projectKey === null
            ? null
            : ($this->lookup->find($projectKey) ?? abort(404, 'Project not found.'));

        $status = $validated['status'] ?? IssueStatus::Unresolved->value;
        $sort = $validated['sort'] ?? '-last_seen';

        $issues = Issue::query()
            ->with('project:id,name,repository')
            ->when($projectModel, fn ($query) => $query->whereBelongsTo($projectModel))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($validated['level'] ?? null, fn ($query, string $level) => $query->where('level', $level))
            ->when($validated['search'] ?? null, function ($query, string $search) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $query->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('culprit', 'like', $like));
            })
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 25)
            ->withQueryString();

        return IssueResource::collection($issues);
    }

    /**
     * GET /api/v1/issues/{issue}: the issue with its latest event in detail.
     */
    public function show(Issue $issue): IssueResource
    {
        return new IssueResource($issue->load(['project:id,name,repository', 'latestEvent']));
    }

    /**
     * PATCH /api/v1/issues/{issue} {"status": "resolved"|"ignored"|"unresolved"}
     */
    public function update(Request $request, Issue $issue): IssueResource
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(IssueStatus::class)],
        ]);

        match (IssueStatus::from($validated['status'])) {
            IssueStatus::Resolved => $issue->resolve(),
            IssueStatus::Ignored => $issue->ignore(),
            IssueStatus::Unresolved => $issue->unresolve(),
        };

        return new IssueResource($issue->load('project:id,name,repository'));
    }

    /**
     * GET /api/v1/issues/{issue}/events: newest first, summaries only.
     */
    public function events(Request $request, Issue $issue): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $events = $issue->events()
            ->select(['id', 'project_id', 'issue_id', 'event_id', 'level', 'environment', 'release', 'platform', 'occurred_at', 'received_at'])
            ->latest('received_at')
            ->latest('id')
            ->paginate($validated['per_page'] ?? 25)
            ->withQueryString();

        return EventSummaryResource::collection($events);
    }
}
