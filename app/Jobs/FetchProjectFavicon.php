<?php

namespace App\Jobs;

use App\Models\Project;
use App\Models\ProjectFavicon;
use App\Support\Favicons\FaviconFetcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Fetches and stores a project's favicon from its domains. Runs when the
 * domains change and from the Refresh favicon action. A project whose
 * domains have no working favicon ends up with none.
 */
class FetchProjectFavicon implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $projectId) {}

    public function handle(FaviconFetcher $fetcher): void
    {
        $project = Project::query()->find($this->projectId);

        if ($project === null) {
            return;
        }

        $favicon = $fetcher->fetch($project->domains());

        if ($favicon === null) {
            $project->favicon()->delete();

            return;
        }

        ProjectFavicon::query()->updateOrCreate(['project_id' => $project->id], [
            'mime_type' => $favicon->mimeType,
            'content' => base64_encode($favicon->content),
            'source_url' => $favicon->sourceUrl,
        ]);
    }
}
