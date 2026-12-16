<?php

use App\Http\Controllers\Api\HubController;
use App\Http\Middleware\EnsureHubToken;
use Illuminate\Support\Facades\Route;

// Read by the hub (me.ugosullivan.com). Prefixed with /api by bootstrap/app.php.
Route::prefix('hub')
    ->middleware([EnsureHubToken::class, 'throttle:60,1'])
    ->controller(HubController::class)
    ->group(function () {
        Route::get('/summary', 'summary');
        Route::get('/placements', 'placements');
        Route::get('/listings', 'listings');
    });
