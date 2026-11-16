<?php

namespace App\Providers;

use App\Storage\OriginalStore;
use App\Storage\S3OriginalStore;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(S3OriginalStore::class, fn () => new S3OriginalStore(config('ftdsk.originals')));
        $this->app->bind(OriginalStore::class, S3OriginalStore::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
