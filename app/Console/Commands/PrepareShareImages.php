<?php

namespace App\Console\Commands;

use App\Jobs\PrepareShareImages as PrepareShareImagesJob;
use App\Models\Album;
use App\Services\ShareImages;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Paskelbtos galerijos, kurių dabartinis viršelis dar neturi nuorodos paveikslų: pakeistas ar ištrintas viršelis,
 * pakeista kalba, anksčiau sukurtos galerijos. Tą patį viršelį pakartotinai stato tik po retry_after_seconds:
 * sugadintas failas nesiliauja nepavykęs, bet tokių užduočių susidaro kelios per parą, ne kas paleidimą.
 */
class PrepareShareImages extends Command
{
    protected $signature = 'ftdsk:prepare-share-images';

    protected $description = 'Pastato trūkstamų galerijų nuorodos paveikslų sudarymą';

    public function handle(ShareImages $images): int
    {
        $queued = 0;

        Album::query()->published()->with('account')->chunkById(200, function (Collection $albums) use ($images, &$queued): void {
            $covers = Album::coversOf($albums);

            foreach ($albums as $album) {
                $cover = $covers->get($album->id);
                $missing = $cover === null ? [] : $images->missing($album, $cover);

                if ($missing !== [] && Cache::add('share-image:'.$cover->id.':'.implode(',', $missing), true, (int) config('ftdsk.share_image.retry_after_seconds'))) {
                    PrepareShareImagesJob::dispatch($album->id, (string) config('ftdsk.processing.backfill_queue'));
                    $queued++;
                }
            }
        });

        $this->line('queued: '.$queued);

        return self::SUCCESS;
    }
}
