<?php

namespace App\Console\Commands;

use App\Models\Photo;
use App\Services\OriginalRestorer;
use App\Services\RestoreOutcome;
use App\Storage\ArchiveMismatch;
use App\Storage\ArchiveStoreUnavailable;
use App\Storage\OriginalMismatch;
use App\Storage\OriginalStoreUnavailable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Operatoriaus komanda: grąžina vieną dingusį originalą iš antros kopijos (B-02, PR 6, 3 priėmimo punktas).
 * Tvarkaraštyje jos nėra. Klaidos kodas reiškia, kad originalo patikrintu pavidalu saugykloje neužtikrinta
 * (su --dry-run – kad atkurti nepavyktų).
 */
class RestoreOriginal extends Command
{
    protected $signature = 'ftdsk:restore-original
        {photo : nuotraukos id}
        {--dry-run : nieko nerašyti; jei objekto nėra, patikrinti kopiją}';

    protected $description = 'Atkuria dingusį originalą iš antros kopijos (esamo objekto neperrašo)';

    public function handle(OriginalRestorer $restorer): int
    {
        $photo = Photo::query()->whereKey($this->argument('photo'))->first();

        if ($photo === null) {
            $this->error('no such photo');

            return self::FAILURE;
        }

        $this->line('key: '.$photo->original_key);

        try {
            $outcome = $restorer->restore($photo, (bool) $this->option('dry-run'));
        } catch (OriginalMismatch $exception) {
            return $this->problem($photo, 'the object in storage differs from the database, it was not overwritten', $exception);
        } catch (ArchiveMismatch $exception) {
            return $this->problem($photo, 'the second copy differs from the database, nothing written', $exception);
        } catch (OriginalStoreUnavailable|ArchiveStoreUnavailable $exception) {
            return $this->problem($photo, 'storage did not answer, run again later', $exception);
        } catch (RuntimeException $exception) {
            // Nėra kontrolinės sumos, saugykla atsisako (4xx) ar nepavyko laikinas failas.
            return $this->problem($photo, 'cannot restore', $exception);
        }

        $this->line(match ($outcome) {
            RestoreOutcome::Restored => 'restored and verified (SHA-256 matches the database)',
            RestoreOutcome::WouldRestore => 'would restore: the object is missing, the second copy matches the database',
            RestoreOutcome::AlreadyPresent => 'already in storage and matches the database, nothing written',
            RestoreOutcome::NoCopy => 'the object is missing and there is no second copy',
            RestoreOutcome::PastTrashTerm => 'past the trash term: it is erased or about to be, nothing written',
            RestoreOutcome::WrittenDiffers => 'WRITTEN BUT WRONG: the new object differs from the database, remove it by hand before running again',
            RestoreOutcome::WrittenUnverified => 'written but not verified, run again to check it',
        });

        if ($outcome === RestoreOutcome::NoCopy && $photo->archived_at !== null) {
            // Duomenų bazė sako „kopija yra“, o jos nėra: tai ne įprastas atvejis.
            $this->error('the database says a copy was made, but it is not there');
            Log::error('Second copy is missing although archived_at is set.', ['photo' => $photo->id]);
        }

        return in_array($outcome, [RestoreOutcome::Restored, RestoreOutcome::WouldRestore, RestoreOutcome::AlreadyPresent], true)
            ? self::SUCCESS
            : self::FAILURE;
    }

    private function problem(Photo $photo, string $summary, Throwable $exception): int
    {
        Log::error('Restoring an original failed.', ['photo' => $photo->id, 'error' => $exception->getMessage()]);

        $this->error($summary);
        $this->line($exception->getMessage());

        return self::FAILURE;
    }
}
