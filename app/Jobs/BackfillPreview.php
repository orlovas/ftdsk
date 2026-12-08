<?php

namespace App\Jobs;

use App\Models\Photo;
use App\Services\PreviewBackfill;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Vienos nuotraukos trūkstamas variantas (D-283). Eilė processing.backfill_queue: darbuotojas ją ima tik tada, kai tuščios
 * „mail“ ir „previews“, todėl nauji įkėlimai nelaukia. Nepavykus – kartojama kaip įprasta užduotis; nuotrauka nekeičiama.
 */
final class BackfillPreview implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 300;

    public int $timeout;

    public int $uniqueFor;

    public function __construct(
        public readonly string $photoId,
        public readonly string $variant,
    ) {
        $this->timeout = (int) config('ftdsk.processing.timeout_seconds');
        $this->uniqueFor = (int) config('ftdsk.processing.unique_for_seconds');
        $this->onQueue((string) config('ftdsk.processing.backfill_queue'));
    }

    public function uniqueId(): string
    {
        return $this->photoId.':'.$this->variant;
    }

    public function handle(PreviewBackfill $backfill): void
    {
        $photo = Photo::query()->find($this->photoId);

        if ($photo !== null) {
            $backfill->add($photo, $this->variant);
        }
    }
}
