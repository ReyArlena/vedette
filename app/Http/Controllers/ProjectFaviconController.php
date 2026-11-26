<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Response;

/**
 * Serves a project's stored favicon to the panel. The URL carries a version
 * (see ProjectFavicon::url()), so browsers may keep the image for good.
 */
class ProjectFaviconController extends Controller
{
    public function __invoke(Project $project): Response
    {
        $favicon = $project->favicon;

        abort_if($favicon === null, 404);

        return response($favicon->image(), 200, [
            'Content-Type' => $favicon->mime_type,
            'Cache-Control' => 'private, max-age=31536000, immutable',
            // The image came from another site: never let a browser treat it
            // as anything but an image, even when opened on its own.
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
