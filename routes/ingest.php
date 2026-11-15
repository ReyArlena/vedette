<?php

use App\Http\Controllers\IngestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Ingest Routes
|--------------------------------------------------------------------------
|
| Sentry compatible endpoints, mounted under /api with no middleware group:
| no sessions, cookies or CSRF. A DSN of https://<key>@host/<id> makes SDKs
| post to /api/<id>/envelope/.
|
*/

Route::post('{project}/envelope', [IngestController::class, 'envelope'])->whereNumber('project')->name('ingest.envelope');
Route::post('{project}/store', [IngestController::class, 'store'])->whereNumber('project')->name('ingest.store');
