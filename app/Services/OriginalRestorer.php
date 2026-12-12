<?php

namespace App\Services;

use App\Models\Photo;
use App\Storage\ArchiveMismatch;
use App\Storage\ArchiveStore;
use App\Storage\ArchiveStoreUnavailable;
use App\Storage\OriginalCopy;
use App\Storage\OriginalMismatch;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Support\StreamPath;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Grąžina dingusį originalą iš antros kopijos į originalų saugyklą tuo pačiu raktu (B-02, PR 6; 5 invariantas).
 *
 * Rašoma tik kai objekto nėra, ir tik turinys, kurio dydis ir SHA-256 sutampa su duomenų baze; po įrašymo objektas
 * perskaitomas ir sutikrinamas dar kartą. Nieko netrina ir neperrašo (1 ir 2 invariantai), duomenų bazės nekeičia.
 * Baitai eina per programą per laikiną failą, kaip kopijuojant (PhotoArchiver): tai operatoriaus rankinis veiksmas.
 * Praėjus šiukšlinės terminui nerašoma: kitaip atkūrimas, sutapęs su TrashPurger, paliktų jau ištrintos nuotraukos
 * originalą, kurio niekas nebeištrintų.
 */
final class OriginalRestorer
{
    public function __construct(
        private readonly OriginalStore $originals,
        private readonly ArchiveStore $archive,
        private readonly OriginalCopy $reader,
    ) {}

    /**
     * Klaida po įrašymo nemetama: iškvietėjas turi žinoti, kad objektas jau įrašytas (Written*).
     *
     * @param  bool  $dryRun  kai objekto nėra, patikrina kopiją, bet nieko neįrašo
     *
     * @throws OriginalMismatch kai originalų saugykloje jau esantis objektas skiriasi nuo duomenų bazės
     * @throws ArchiveMismatch kai kopija skiriasi nuo duomenų bazės: nieko neįrašyta
     * @throws OriginalStoreUnavailable kai originalų saugykla neatsako ar skaitymas nutrūko
     * @throws ArchiveStoreUnavailable kai antra saugykla neatsako
     * @throws RuntimeException kai nuotrauka neturi kontrolinės sumos, saugykla atsisako ar nepavyko laikinas failas
     */
    public function restore(Photo $photo, bool $dryRun = false): RestoreOutcome
    {
        if ($this->pastTrashTerm($photo)) {
            return RestoreOutcome::PastTrashTerm;
        }

        $key = $photo->original_key;
        $sha256 = $photo->sha256;
        $bytes = $photo->bytes;

        if ($sha256 === null || $bytes === null) {
            throw new RuntimeException('Photo '.$photo->id.' has no checksum, nothing to verify a copy against.');
        }

        if ($this->storedAndVerified($key, $bytes, $sha256)) {
            return RestoreOutcome::AlreadyPresent;
        }

        if (! $this->archive->exists($key)) {
            return RestoreOutcome::NoCopy;
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        try {
            $this->fetchCopy($key, $temporary, $bytes, $sha256);

            if ($dryRun) {
                return RestoreOutcome::WouldRestore;
            }

            // Antrą kartą: skaitymas galėjo užtrukti ilgiau už atsargą, o galerija – būti atblokuota.
            if ($this->pastTrashTerm($photo->refresh())) {
                return RestoreOutcome::PastTrashTerm;
            }

            $written = $this->originals->restore($key, StreamPath::of($temporary));
        } finally {
            fclose($temporary);
        }

        if (! $written) {
            // Objektas atsirado tarp patikros ir rašymo: jį tik sulyginame.
            if (! $this->storedAndVerified($key, $bytes, $sha256)) {
                throw new OriginalStoreUnavailable('The object '.$key.' is not there.');
            }

            return RestoreOutcome::AlreadyPresent;
        }

        // Įrašas žurnale iš karto: rašymas į „o/“ turi likti matomas, net jei patikra po jo nepavyktų.
        Log::info('Original written from the second copy.', ['photo' => $photo->id]);

        return $this->checkWritten($photo, $bytes, $sha256);
    }

    /**
     * Kol terminas nepraėjo, iki fizinio trynimo lieka dar bent trash.purge_grace_minutes – pradėtam atkūrimui baigti.
     * Užblokuotos galerijos netrinamos (Photo::dueForPurge), todėl jose atkurti galima.
     */
    private function pastTrashTerm(Photo $photo): bool
    {
        if ($photo->purged_at !== null) {
            return true;
        }

        $album = $photo->album;
        $removed = $photo->deleted_at ?? $album->trashed_at;

        return $album->blocked_at === null && $removed !== null
            && $removed <= Photo::trashTermEnd();
    }

    private function checkWritten(Photo $photo, int $bytes, string $sha256): RestoreOutcome
    {
        try {
            if ($this->storedAndVerified($photo->original_key, $bytes, $sha256)) {
                return RestoreOutcome::Restored;
            }

            $outcome = RestoreOutcome::WrittenUnverified;
            $error = 'The object is not there.';
        } catch (OriginalMismatch $exception) {
            $outcome = RestoreOutcome::WrittenDiffers;
            $error = $exception->getMessage();
        } catch (RuntimeException $exception) {
            $outcome = RestoreOutcome::WrittenUnverified;
            $error = $exception->getMessage();
        }

        Log::error('Restored original not verified.', ['photo' => $photo->id, 'outcome' => $outcome->name, 'error' => $error]);

        return $outcome;
    }

    /**
     * @param  resource  $target
     */
    private function fetchCopy(string $key, $target, int $bytes, string $sha256): void
    {
        $source = $this->archive->read($key);

        try {
            if (stream_copy_to_stream($source, $target) === false || ! fflush($target)) {
                throw new RuntimeException('Writing to the temporary file failed.');
            }
        } finally {
            fclose($source);
        }

        $received = (int) ftell($target);

        if ($received < $bytes) {
            // Kaip OriginalCopy::copyVerified: trumpiau – greičiausiai nutrūko skaitymas, o ne pakeista kopija.
            throw new ArchiveStoreUnavailable('Reading the copy of '.$key.' ended after '.$received.' of '.$bytes.' bytes; the same number every time means the copy itself is truncated.');
        }

        rewind($target);
        $hash = hash_init('sha256');
        hash_update_stream($hash, $target);
        $actual = hash_final($hash);

        // SHA-256 apima ir dydį: ilgesnė kopija nesutaps.
        if (! hash_equals($sha256, $actual)) {
            throw ArchiveMismatch::stored($key, $sha256, $actual);
        }
    }

    /**
     * Perskaito objektą originalų saugykloje ir sulygina su duomenų baze. false – objekto nėra.
     *
     * @phpstan-impure
     */
    private function storedAndVerified(string $key, int $bytes, string $sha256): bool
    {
        $size = $this->originals->size($key);

        if ($size === null) {
            return false;
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        try {
            $this->reader->copyVerified($key, $temporary, $bytes, $sha256, $size);
        } finally {
            fclose($temporary);
        }

        return true;
    }
}
