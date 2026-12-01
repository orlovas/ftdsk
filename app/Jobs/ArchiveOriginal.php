<?php

namespace App\Jobs;

use App\Models\Photo;
use App\Services\ArchiveProblems;
use App\Services\PhotoArchiver;
use App\Storage\ArchiveStoreUnavailable;
use App\Storage\OriginalStoreUnavailable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vienos nuotraukos originalo kopija į antrą saugyklą (D-110, D-167). Eilės jungtis „archive“ (config/queue.php),
 * darbuotojas – compose paslauga „archive-worker“. Skaičiai – config/ftdsk.php, archive.copy.
 *
 * Neprieinama saugykla (originalų ar antra) klaida nelaikoma: užduotis atidedama (release) ir kartojama iki „tries“
 * ribos, o antros saugyklos sutrikimas dar ir atidaro jungiklį, todėl kiti kopijavimai net nebandomi. Bet kuri kita
 * išimtis (kitoks turinys, originalo nėra) užduoties nekartoja (maxExceptions = 1): nuotrauka pažymima problema ir kurį
 * laiką nestatoma iš naujo. Tai ir apsaugo nuo besikaupiančių *.part failų dėžėje (6a).
 */
class ArchiveOriginal implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Visi bandymai, įskaitant atidėjimus dėl neprieinamos saugyklos. */
    public int $tries;

    /** Tikra klaida kartojama nebus: pakartojimas to paties rezultato neduos. */
    public int $maxExceptions = 1;

    public int $timeout;

    public int $uniqueFor;

    /** Viršijus laiką kartoti iškart nebėra prasmės: nuotrauka pažymima problema. */
    public bool $failOnTimeout = true;

    public function __construct(public readonly string $photoId)
    {
        $this->tries = (int) config('ftdsk.archive.copy.tries');
        $this->timeout = (int) config('ftdsk.archive.copy.timeout_seconds');
        $this->uniqueFor = (int) config('ftdsk.archive.copy.unique_for_seconds');
        $this->onConnection((string) config('ftdsk.archive.copy.connection'));
    }

    public function uniqueId(): string
    {
        return $this->photoId;
    }

    public function handle(PhotoArchiver $archiver, ArchiveProblems $problems): void
    {
        // Antros saugyklos sutrikimo metu nauji bandymai net nepradedami: nei ryšio, nei nebaigto *.part failo.
        if ($problems->breakerOpen()) {
            $this->release((int) config('ftdsk.archive.copy.unavailable_release_seconds'));

            return;
        }

        $photo = Photo::query()->find($this->photoId);

        if ($photo === null) {
            return;
        }

        try {
            $archiver->archive($photo);
        } catch (ArchiveStoreUnavailable $exception) {
            $problems->openBreaker();

            $this->postpone($photo, $exception);
        } catch (OriginalStoreUnavailable $exception) {
            $this->postpone($photo, $exception);
        }
    }

    public function failed(Throwable $exception): void
    {
        // Pasibaigę bandymai dėl neprieinamos saugyklos yra sutrikimas, ne nuotraukos problema: kitas komandos paleidimas
        // pastatys užduotį iš naujo.
        if ($exception instanceof MaxAttemptsExceededException) {
            Log::warning('Original copy postponed too many times.', ['photo' => $this->photoId]);

            return;
        }

        app(ArchiveProblems::class)->record($this->photoId, $exception::class, $exception->getMessage());
    }

    private function postpone(Photo $photo, Throwable $exception): void
    {
        Log::warning('Storage unavailable, original copy postponed.', ['photo' => $photo->id, 'error' => $exception->getMessage()]);

        $this->release((int) config('ftdsk.archive.copy.unavailable_release_seconds'));
    }
}
