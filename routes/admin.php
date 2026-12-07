<?php

// Administravimo ekranai (ADR-B17). Šis failas įjungiamas iš routes/web.php jau su AuthenticateAdmin ir priešdėliu
// /admin, vardai su „admin.“. Čia – tik GET (D-198, D-211): rašymo maršrutus tikrina tests/Architecture.

use App\Admin\Http\Controllers\AccountController;
use App\Admin\Http\Controllers\AccountsController;
use App\Admin\Http\Controllers\ActionLogController;
use App\Admin\Http\Controllers\AlbumsController;
use App\Admin\Http\Controllers\HomeController;
use App\Admin\Http\Controllers\InvitesController;
use App\Admin\Http\Controllers\JobsController;
use App\Admin\Http\Controllers\PhotosController;
use App\Admin\Http\Controllers\ZipPartsController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/accounts', AccountsController::class)->name('accounts');
Route::get('/accounts/{id}', AccountController::class)->name('accounts.show');
Route::get('/invites', InvitesController::class)->name('invites');
Route::get('/albums', AlbumsController::class)->name('albums');
Route::get('/jobs', JobsController::class)->name('jobs');
Route::get('/photos', PhotosController::class)->name('photos');
Route::get('/zip-parts', ZipPartsController::class)->name('zip-parts');
Route::get('/log', ActionLogController::class)->name('log');
