<?php

use App\Http\Controllers\IngestController;
use App\Http\Middleware\IngestCors;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Ingest Routes
|--------------------------------------------------------------------------
|
| Sentry compatible endpoints, mounted under /api with no middleware group:
| no sessions, cookies or CSRF. A DSN of https://<key>@host/<id> makes SDKs
| post to /api/<id>/envelope/. Browser SDKs are allowed per project by the
| IngestCors middleware.
|
*/

Route::middleware(IngestCors::class)->whereNumber('project')->group(function (): void {
    Route::post('{project}/envelope', [IngestController::class, 'envelope'])->name('ingest.envelope');
    Route::post('{project}/store', [IngestController::class, 'store'])->name('ingest.store');

    // Browser SDKs ask permission first (CORS preflight); the middleware answers.
    Route::options('{project}/envelope', [IngestController::class, 'preflight'])->name('ingest.envelope.preflight');
    Route::options('{project}/store', [IngestController::class, 'preflight'])->name('ingest.store.preflight');
});
