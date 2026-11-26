<?php

namespace App\Models;

use Database\Factories\ProjectFaviconFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The favicon fetched from one of a project's domains, see FaviconFetcher.
 */
#[Fillable(['project_id', 'mime_type', 'content', 'source_url'])]
class ProjectFavicon extends Model
{
    /** @use HasFactory<ProjectFaviconFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The raw image bytes.
     */
    public function image(): string
    {
        return (string) base64_decode($this->content, true);
    }

    /**
     * Where the panel loads this image from. The version changes whenever
     * the image does, so browsers can cache it for good.
     */
    public function url(): string
    {
        return route('filament.admin.projects.favicon', [
            'project' => $this->project_id,
            'v' => $this->updated_at?->getTimestamp(),
        ]);
    }
}
