<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\LocalPreviewController;
use App\Http\Controllers\UploadController;
use App\Http\Middleware\AuthenticateDevice;
use App\Http\Middleware\EnsureAlbumOwner;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::get('/invite/{token}', [InviteController::class, 'show'])->name('invite.show');
Route::post('/invite/{token}', [InviteController::class, 'activate'])
    ->middleware('throttle:10,1')
    ->name('invite.activate');

Route::middleware(AuthenticateDevice::class)->prefix('app')->group(function () {
    Route::get('/', [AlbumController::class, 'index'])->name('app.albums');

    Route::get('/albums/new', [UploadController::class, 'create'])->name('app.albums.create');
    Route::post('/albums', [AlbumController::class, 'store'])->name('app.albums.store');

    Route::middleware(EnsureAlbumOwner::class)->prefix('albums/{album}')->group(function () {
        Route::get('/', [UploadController::class, 'show'])->name('app.albums.show');
        Route::post('/uploads/plan', [UploadController::class, 'plan'])->name('app.albums.uploads.plan');
        Route::post('/uploads', [UploadController::class, 'open'])->name('app.albums.uploads.open');
        Route::post('/photos/{photo}/uploaded', [UploadController::class, 'uploaded'])->name('app.albums.photos.uploaded');
    });

    Route::post('/account/email', [AccountController::class, 'email'])->middleware('throttle:10,1')->name('app.account.email');

    Route::get('/devices', [DeviceController::class, 'index'])->name('app.devices');
    Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])->name('app.devices.revoke');
});

// Vietoje Bunny peržiūras atiduoda pati programa (tik PREVIEWS_DRIVER=folder).
if (config('ftdsk.previews.driver') === 'folder') {
    Route::get('/_previews/{key}', [LocalPreviewController::class, 'show'])->where('key', 'p/.+')->name('previews.local');
}

// Paskutinis: bet koks kitas dviejų dalių kelias gali būti galerija. Fotografo adreso dalis atitinka PhotographerSlug,
// o rezervuoti žodžiai (app, invite ...) negali tapti adresu, todėl su ankstesniais maršrutais nesusidurs.
Route::get('/{photographer}/{gallery}', [GalleryController::class, 'show'])
    ->where(['photographer' => '[a-z0-9]+(?:-[a-z0-9]+)*', 'gallery' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
    ->name('gallery.show');
