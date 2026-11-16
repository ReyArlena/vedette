<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\IssueController;
use App\Http\Controllers\Api\V1\ProjectController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
|
| For agents and scripts. Authenticate with a personal access token from the
| panel's API tokens page: "Authorization: Bearer <token>". Read tokens can
| use every GET route; changing an issue's status needs a read and write
| token. The rate limit comes from the Settings page (unlimited by default).
| The Sentry ingest endpoints (/api/{id}/envelope) are separate and only
| accept project DSN keys.
|
*/

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware(['auth:sanctum', 'throttle:api'])
    ->group(function (): void {
        Route::middleware('ability:read,write')->group(function (): void {
            Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
            Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
            Route::get('projects/{project}/issues', [IssueController::class, 'index'])->name('projects.issues');

            Route::get('issues', [IssueController::class, 'index'])->name('issues.index');
            Route::get('issues/{issue}', [IssueController::class, 'show'])->whereNumber('issue')->name('issues.show');
            Route::get('issues/{issue}/events', [IssueController::class, 'events'])->whereNumber('issue')->name('issues.events');

            Route::get('events/{event}', [EventController::class, 'show'])->whereNumber('event')->name('events.show');
        });

        Route::patch('issues/{issue}', [IssueController::class, 'update'])
            ->whereNumber('issue')
            ->middleware('abilities:write')
            ->name('issues.update');
    });
