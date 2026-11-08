<?php

use App\Http\Controllers\TestErrorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Test Error Routes (local only)
|--------------------------------------------------------------------------
|
| Raise sample errors so Vedette reports them to itself. Only registered
| when APP_ENV=local.
|
*/

Route::get('_test/errors', [TestErrorController::class, 'index'])->name('test-errors.index');
Route::get('_test/errors/{type}', [TestErrorController::class, 'trigger'])->name('test-errors.trigger');
