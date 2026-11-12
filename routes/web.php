<?php

use App\Http\Controllers\MagicLinkController;
use Illuminate\Support\Facades\Route;

// The Filament panel is served from the site root, so "/" must stay unclaimed here.

// Signed login links from alert emails, see MagicLinkController.
Route::get('magic/issues/{issue}/{user}', MagicLinkController::class)
    ->middleware('throttle:30,1')
    ->name('magic-link.issue');
