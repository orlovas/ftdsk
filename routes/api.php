<?php

use App\Http\Controllers\Api\AlbumController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\PhotoController;
use App\Http\Controllers\Api\SectionController;
use App\Http\Controllers\Api\SelectionController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureApiAlbumOwner;
use Illuminate\Support\Facades\Route;

// Stripe vebhukas (D-487): be tokeno ir be vėliavos FTDSK_BILLING_ENABLED; įleidžia tik Stripe-Signature (StripeSignature).
Route::post('/stripe/webhook', StripeWebhookController::class)->middleware('throttle:stripe-webhook')->name('stripe.webhook');

// Lightroom įskiepio API (docs/api.md). Be sesijos, slapukų ir CSRF: įleidžia tik tokenas.
Route::middleware(['throttle:api', AuthenticateApiToken::class])->prefix('v1')->group(function () {
    Route::get('/me', [MeController::class, 'show'])->name('api.v1.me');
    Route::get('/albums', [AlbumController::class, 'index'])->name('api.v1.albums');
    Route::post('/albums', [AlbumController::class, 'store'])->name('api.v1.albums.store');

    Route::middleware(EnsureApiAlbumOwner::class)->prefix('albums/{album}')->group(function () {
        Route::get('/', [AlbumController::class, 'show'])->name('api.v1.albums.show');
        Route::patch('/', [AlbumController::class, 'update'])->name('api.v1.albums.update');
        Route::post('/sections', [SectionController::class, 'store'])->name('api.v1.albums.sections.store');
        Route::patch('/sections', [SectionController::class, 'rename'])->name('api.v1.albums.sections.rename');
        Route::put('/sections/order', [SectionController::class, 'order'])->name('api.v1.albums.sections.order');
        Route::put('/order', [PhotoController::class, 'order'])->name('api.v1.albums.order');
        Route::post('/uploads', [UploadController::class, 'store'])->name('api.v1.albums.uploads.store');
        Route::post('/uploads/{photo}/complete', [UploadController::class, 'complete'])->name('api.v1.albums.uploads.complete');
        Route::get('/selections', [SelectionController::class, 'index'])->name('api.v1.albums.selections');
        Route::delete('/photos/{photo}', [PhotoController::class, 'destroy'])->name('api.v1.albums.photos.destroy');
    });
});
