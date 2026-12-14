<?php

use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\SectionController;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureApiAlbumOwner;
use Illuminate\Support\Facades\Route;

// Lightroom įskiepio API (docs/api.md). Be sesijos, slapukų ir CSRF: įleidžia tik tokenas.
Route::middleware(['throttle:api', AuthenticateApiToken::class])->prefix('v1')->group(function () {
    Route::get('/me', [MeController::class, 'show'])->name('api.v1.me');

    Route::middleware(EnsureApiAlbumOwner::class)->prefix('albums/{album}')->group(function () {
        Route::post('/sections', [SectionController::class, 'store'])->name('api.v1.albums.sections.store');
        Route::patch('/sections', [SectionController::class, 'rename'])->name('api.v1.albums.sections.rename');
        Route::put('/sections/order', [SectionController::class, 'order'])->name('api.v1.albums.sections.order');
    });
});
