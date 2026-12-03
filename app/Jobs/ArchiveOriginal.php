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
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vienos nuotraukos originalo kopija į antrą saugyklą (D-110, D-167). Eilės jungtis „archive“ (config/queue.php),
 * darbuotojas – compose paslauga „archive-worker“. Skaičiai – config/ftdsk.php, archive.copy.
 *
 * Neprieinama saugykla (originalų ar antra) klaida nelaikoma: užduotis atidedama (release) ir kartojama iki „tries“
 * ribos, o antros saugyklos sutrikimas dar ir atidaro jungiklį, todėl kiti kopijavimai net nebandomi. Bet kuri kita
 * išimtis (kitoks turinys, originalo nėra), laiko viršijimas ir proceso žūtis (OOM, SIGKILL) užduoties nekartoja
 * (maxExceptions = 1): nuotrauka pažymima problema ir kurį laiką nestatoma iš naujo. Tai ir apsaugo nuo besikaupiančių
 * *.part failų dėžėje (6a). Tokios žūties ir laiko viršijimo atveju laikinas failas lieka konteinerio /tmp, kol konteineris
 * perkuriamas (kaip PhotoProcessor): originalo ten nėra, tik laikina kopija.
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

    /** Proceso žūtis be išimties (OOM, SIGKILL) eikvoja maxExceptions kaip klaida, o ne tik bandymus (kaip ProcessPhoto). */
    public bool $countCrashesAsExceptions = true;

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
            $this->markPostponed();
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
        // pastatys užduotį iš naujo. Bet MaxAttemptsExceededException meta ir eilė, kai užduotis žuvo ar viršijo laiką
        // (TimeoutExceededException yra jos vaikas): tada nei atidėjimo žymos, nei sėkmės nebuvo, ir nuotrauka
        // pažymima problema, kitaip komanda ją statytų iš naujo kas 15 min. be galo.
        if ($exception instanceof MaxAttemptsExceededException && ! $exception instanceof TimeoutExceededException && Cache::has(self::postponedKey($this->photoId))) {
            Log::warning('Original copy postponed too many times.', ['photo' => $this->photoId]);

            return;
        }

        app(ArchiveProblems::class)->record($this->photoId, $exception::class, $exception->getMessage());
    }

    private function postpone(Photo $photo, Throwable $exception): void
    {
        Log::warning('Storage unavailable, original copy postponed.', ['photo' => $photo->id, 'error' => $exception->getMessage()]);

        $this->markPostponed();
        $this->release((int) config('ftdsk.archive.copy.unavailable_release_seconds'));
    }

    /**
     * Žyma, kad bandymai eikvojami dėl neprieinamos saugyklos (atidėjimų), o ne dėl žūčių ar laiko viršijimo.
     * Galioja tiek, kiek užduotis gali gyventi eilėje.
     */
    private function markPostponed(): void
    {
        Cache::put(self::postponedKey($this->photoId), true, $this->uniqueFor);
    }

    private static function postponedKey(string $photoId): string
    {
        return 'archive-copy-postponed:'.$photoId;
    }
}
