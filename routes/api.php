<?php

use App\Http\Controllers\Api\MeController;
use App\Http\Middleware\AuthenticateApiToken;
use Illuminate\Support\Facades\Route;

// Lightroom įskiepio API (docs/api.md). Be sesijos, slapukų ir CSRF: įleidžia tik tokenas.
Route::middleware(['throttle:api', AuthenticateApiToken::class])->prefix('v1')->group(function () {
    Route::get('/me', [MeController::class, 'show'])->name('api.v1.me');
});
