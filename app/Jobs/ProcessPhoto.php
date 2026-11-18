<?php

namespace App\Jobs;

use App\Models\Photo;
use App\Services\PhotoProcessor;
use App\Services\PhotoTransitions;
use App\Storage\OriginalStoreUnavailable;
use App\Storage\PreviewStoreUnavailable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vienos nuotraukos apdorojimas (D-029). Skaičiai ir eilė – config/ftdsk.php.
 *
 * Klaida (sugadintas failas) eikvoja „maxExceptions“: po jų nuotrauka tampa „failed“. Neprieinama saugykla
 * klaida nelaikoma: užduotis atidedama (release) ir kartojama iki „tries“ ribos. Laiko riba viršyta – „failed“
 * iš karto (failOnTimeout). Kitų albumo nuotraukų tai neliečia.
 */
class ProcessPhoto implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Visi bandymai, įskaitant atidėjimus dėl neprieinamos saugyklos. */
    public int $tries;

    /** Tikros klaidos (ne atidėjimai), po kurių nuotrauka tampa „failed“. */
    public int $maxExceptions;

    public int $timeout;

    public int $uniqueFor;

    public bool $failOnTimeout = true;

    /**
     * Procesas žūsta be išimties (OOM-SIGKILL, segfault libvips): be šios žymos eilė to neskaičiuoja kaip klaidos ir
     * „toksiškas“ failas kartotų žūtį iki „tries“ ribos (60). Su žyma tai eikvoja „maxExceptions“ kaip įprasta klaida.
     */
    public bool $countCrashesAsExceptions = true;

    public function __construct(public readonly string $photoId)
    {
        $this->tries = (int) config('ftdsk.processing.max_attempts');
        $this->maxExceptions = (int) config('ftdsk.processing.tries');
        $this->timeout = (int) config('ftdsk.processing.timeout_seconds');
        $this->uniqueFor = (int) config('ftdsk.processing.unique_for_seconds');
        $this->onQueue((string) config('ftdsk.processing.queue'));
    }

    public function uniqueId(): string
    {
        return $this->photoId;
    }

    public function backoff(): int
    {
        return (int) config('ftdsk.processing.retry_after_seconds');
    }

    public function handle(PhotoProcessor $processor): void
    {
        $photo = Photo::query()->find($this->photoId);

        if ($photo === null) {
            return;
        }

        try {
            $processor->process($photo);
        } catch (OriginalStoreUnavailable|PreviewStoreUnavailable $exception) {
            Log::warning('Storage unavailable, processing postponed.', ['photo' => $photo->id, 'error' => $exception->getMessage()]);

            $this->release((int) config('ftdsk.processing.unavailable_release_seconds'));
        }
    }

    public function failed(Throwable $exception): void
    {
        $photo = Photo::query()->find($this->photoId);

        if ($photo === null) {
            return;
        }

        app(PhotoTransitions::class)->failProcessing($photo, $exception::class.': '.$exception->getMessage());
    }
}
