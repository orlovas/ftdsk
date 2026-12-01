<?php

namespace App\Providers;

use App\Processing\PreviewRenderer;
use App\Storage\ArchiveStore;
use App\Storage\BunnyPreviewStore;
use App\Storage\FolderPreviewStore;
use App\Storage\OriginalStore;
use App\Storage\PreviewStore;
use App\Storage\S3OriginalStore;
use App\Storage\SftpArchiveStore;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(S3OriginalStore::class, fn () => new S3OriginalStore(config('ftdsk.originals')));
        $this->app->bind(OriginalStore::class, S3OriginalStore::class);

        $this->app->singleton(ArchiveStore::class, function (): SftpArchiveStore {
            // Be serverio rakto atspaudo prisijungimą galima pasiklausyti, o per jį keliauja visi originalai.
            if (! $this->app->environment(['local', 'testing']) && blank(config('ftdsk.archive.host_fingerprint'))) {
                throw new InvalidArgumentException('ARCHIVE_HOST_FINGERPRINT is required outside local and testing.');
            }

            return new SftpArchiveStore(config('ftdsk.archive'));
        });

        $this->app->bind(PreviewStore::class, fn () => match (config('ftdsk.previews.driver')) {
            'folder' => new FolderPreviewStore(config('ftdsk.previews.folder.path')),
            'bunny' => new BunnyPreviewStore(config('ftdsk.previews.bunny')),
            default => throw new InvalidArgumentException('Unknown previews driver: '.config('ftdsk.previews.driver')),
        });

        $this->app->bind(PreviewRenderer::class, fn () => new PreviewRenderer(
            config('ftdsk.processing.variants'),
            config('ftdsk.processing.fail_on'),
            config('ftdsk.processing.background'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
