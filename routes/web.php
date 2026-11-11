<?php

use App\Http\Controllers\MagicLinkController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Signed login links from alert emails, see MagicLinkController.
Route::get('magic/issues/{issue}/{user}', MagicLinkController::class)
    ->middleware('throttle:30,1')
    ->name('magic-link.issue');
