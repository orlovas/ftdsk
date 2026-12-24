<?php

namespace App\Jobs;

use App\Models\Album;
use App\Services\ShareImages;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Vienos galerijos nuorodos paveikslai. Po skelbimo ir viršelio pasirinkimo – eilėje „previews“, iš tvarkaraščio
 * (ftdsk:prepare-share-images) – „backfill“, kad įkėlimai nelauktų. Jungtis visada duomenų bazės: paveikslas
 * niekada nedaromas pačioje fotografo užklausoje, net kai numatytoji eilė – „sync“.
 * Unikali tik kol laukia ir tik savo eilėje: viršeliui pasikeitus darbo metu statoma nauja, o ilgoje „backfill“
 * eilėje laukianti neatmeta skubios. Antroji randa, kad nieko netrūksta.
 */
final class PrepareShareImages implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 300;

    public int $timeout;

    public int $uniqueFor;

    public function __construct(public readonly string $albumId, ?string $queue = null)
    {
        $this->timeout = (int) config('ftdsk.processing.timeout_seconds');
        $this->uniqueFor = (int) config('ftdsk.processing.unique_for_seconds');
        $this->onConnection((string) config('ftdsk.share_image.connection'));
        $this->onQueue($queue ?? (string) config('ftdsk.processing.queue'));
    }

    public function uniqueId(): string
    {
        return $this->albumId.':'.$this->queue;
    }

    public function handle(ShareImages $images): void
    {
        $album = Album::query()->published()->find($this->albumId);

        if ($album !== null) {
            $images->prepare($album);
        }
    }
}
