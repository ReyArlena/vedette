<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CORS for the ingest endpoints, so Sentry SDKs running in a browser can
 * report to a project from the sites that project allows.
 *
 * Only requests carrying an Origin header (browsers) are checked. Server
 * side SDKs send none and are unaffected. This is not authentication: a
 * script outside a browser can send any Origin, so the DSN key is still
 * what authorises an event. It stops other websites from using a key they
 * copied out of your JavaScript.
 */
class IngestCors
{
    /**
     * Request attribute holding the project, so the controller does not
     * query for it a second time.
     */
    public const PROJECT = 'ingest.project';

    /**
     * Headers browser SDKs send that need allowing on a preflight request.
     */
    protected const ALLOWED_HEADERS = 'Content-Type, Content-Encoding, X-Sentry-Auth, Authorization, X-Requested-With, sentry-trace, baggage';

    public function handle(Request $request, Closure $next): Response
    {
        $projectId = (string) $request->route('project');
        $project = ctype_digit($projectId) ? Project::query()->find((int) $projectId) : null;

        $request->attributes->set(self::PROJECT, $project);

        $origin = $request->headers->get('Origin');
        $hasOrigin = is_string($origin) && $origin !== '';
        $allowed = $hasOrigin && $project?->allowsOrigin($origin);

        if ($request->isMethod('OPTIONS')) {
            return $allowed
                ? $this->withCors(response()->noContent(), $project, $origin)->withHeaders([
                    'Access-Control-Allow-Methods' => 'POST, OPTIONS',
                    'Access-Control-Allow-Headers' => self::ALLOWED_HEADERS,
                    'Access-Control-Max-Age' => '3600',
                ])
                : response()->json(['detail' => 'Origin not allowed for this project.'], 403);
        }

        if ($hasOrigin && $project !== null && ! $allowed) {
            return response()->json(['detail' => 'Origin not allowed for this project.'], 403);
        }

        $response = $next($request);

        return $allowed ? $this->withCors($response, $project, $origin) : $response;
    }

    protected function withCors(Response $response, Project $project, string $origin): Response
    {
        if ($project->allowsAnyOrigin()) {
            $response->headers->set('Access-Control-Allow-Origin', '*');
        } else {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Vary', 'Origin', false);
        }

        // Lets the SDK read the back-off instructions on a rate limited response.
        $response->headers->set('Access-Control-Expose-Headers', 'Retry-After, X-Sentry-Rate-Limits');

        return $response;
    }
}
