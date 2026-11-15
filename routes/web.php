<?php

use App\Http\Controllers\AlbumController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\InviteController;
use App\Http\Middleware\AuthenticateDevice;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::get('/invite/{token}', [InviteController::class, 'show'])->name('invite.show');
Route::post('/invite/{token}', [InviteController::class, 'activate'])
    ->middleware('throttle:10,1')
    ->name('invite.activate');

Route::middleware(AuthenticateDevice::class)->prefix('app')->group(function () {
    Route::get('/', [AlbumController::class, 'index'])->name('app.albums');
    Route::get('/devices', [DeviceController::class, 'index'])->name('app.devices');
    Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])->name('app.devices.revoke');
});
