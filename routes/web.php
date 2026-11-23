<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\InviteController;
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
