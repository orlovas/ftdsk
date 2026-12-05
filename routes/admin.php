<?php

// Administravimo ekranai (ADR-B17). Šis failas įjungiamas iš routes/web.php jau su AuthenticateAdmin ir priešdėliu
// /admin, vardai su „admin.“. Čia – tik GET (D-198, D-211): rašymo maršrutus tikrina tests/Architecture.

use App\Admin\Http\Controllers\ActionLogController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'admin.home')->name('home');
Route::get('/log', ActionLogController::class)->name('log');
