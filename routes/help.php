<?php

use App\Http\Controllers\HelpController;
use App\Http\Middleware\SetLocale;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;

// Pagalbos serverio maršrutai. routes/web.php juos priskiria domenui FTDSK_HELP_HOST ir nuima „web“ grupę; tik jie tame
// serveryje ir veikia (HelpHost::guard), tik GET ir HEAD. Formų ir slapukų čia nėra.
Route::get('/', [HelpController::class, 'root']);

// /up savas: vietoje ir CI help.localhost kitaip pirmas atitiktų subdomeno galerijos šabloną, ne programos /up.
Route::get('/up', [HelpController::class, 'up']);

foreach (Locales::all() as $locale) {
    Route::prefix($locale)->middleware(SetLocale::class)->group(function () use ($locale): void {
        Route::get('/', [HelpController::class, 'home'])->defaults('locale', $locale);
        Route::get('/{topic}', [HelpController::class, 'topic'])->defaults('locale', $locale)->where('topic', '[a-z0-9-]+');
        Route::get('/{topic}/{article}', [HelpController::class, 'article'])->defaults('locale', $locale)
            ->where(['topic' => '[a-z0-9-]+', 'article' => '[a-z0-9-]+']);
    });
}
