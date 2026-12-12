<?php

namespace App\Services;

use App\Jobs\VerifyRawFile;
use App\Models\Account;
use App\Models\Album;
use App\Models\RawFile;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Vienintelė vieta, kuri keičia RAW failo būseną (Q-106): uploaded_at, bytes, sha256 ir deleted_at.
 *
 * „Keliama“ – uploaded_at tuščias; „Paruošta“ – saugykloje rastas lygiai deklaruoto dydžio objektas. Atmestas ar
 * apleistas failas turi deleted_at ir tuščią uploaded_at: atkurti jo nėra ko. Atmestas dėl turinio („ne RAW“) dar turi
 * ir sha256 – taip jis atskiriamas nuo nebaigto įkėlimo. Iš saugyklos čia niekas netrinama.
 */
final class RawTransitions
{
    public function __construct(private readonly OriginalStore $originals) {}

    /**
     * Nauja eilutė su galutiniu, nebekeičiamu objekto raktu (5 invariantas). $name – vardas, kurį parinko RawIntake.
     */
    public function startUpload(Album $album, string $name, int $bytes, DateTimeInterface $expiresAt): RawFile
    {
        $raw = new RawFile;
        $raw->id = $raw->newUniqueId();
        $raw->album_id = $album->id;
        $raw->original_key = RawFile::originalKey($album, $raw->id);
        $raw->original_name = $name;
        $raw->bytes_declared = $bytes;
        $raw->upload_expires_at = Carbon::instance($expiresAt);
        $raw->save();

        return $raw;
    }

    /**
     * Tam pačiam, dar keliamam failui išduodama nauja nuoroda. Paruoštam ar atmestam – ne: nauja nuoroda leistų
     * perrašyti originalą (1 invariantas).
     *
     * @throws LogicException kai failas jau ne keliamas
     */
    public function extendUpload(RawFile $raw, DateTimeInterface $expiresAt): RawFile
    {
        return $this->locked($raw, function (RawFile $locked) use ($expiresAt): RawFile {
            if (! $this->isUploading($locked)) {
                throw new LogicException('Only a RAW upload in progress can be extended: '.$locked->id);
            }

            $locked->upload_expires_at = Carbon::instance($expiresAt);
            $locked->save();

            return $locked;
        });
    }

    /**
     * Objektas saugykloje ir jo dydis sutampa su deklaruotu – „Paruošta“; kito dydžio – atmetamas. Kol objekto nėra,
     * nieko nekeičia. Kviesti galima kelis kartus.
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako; būsena tada nekeičiama
     */
    public function confirmUpload(RawFile $raw): RawFile
    {
        if (! $this->isUploading($raw)) {
            return $raw;
        }

        // Į saugyklą kreipiamasi prieš transakciją, kad tinklo užklausa nelaikytų užrakto.
        $actual = $this->originals->size($raw->original_key);

        if ($actual === null) {
            return $raw;
        }

        return $this->locked($raw, function (RawFile $locked) use ($actual): RawFile {
            if (! $this->isUploading($locked)) {
                return $locked;
            }

            if ($actual !== $locked->bytes_declared) {
                $locked->deleted_at = Carbon::now();
                $locked->save();
                Log::warning('RAW upload has an unexpected size.', ['raw' => $locked->id, 'declared' => $locked->bytes_declared, 'actual' => $actual]);

                return $locked;
            }

            $locked->bytes = $actual;
            $locked->uploaded_at = Carbon::now();
            $locked->save();
            VerifyRawFile::dispatch($locked->id)->afterCommit();

            return $locked;
        });
    }

    /** Turinys patikrintas: įrašoma SHA-256, kurią gauna ir atsisiunčiantis. */
    public function markVerified(RawFile $raw, string $sha256): void
    {
        $this->locked($raw, function (RawFile $locked) use ($sha256): RawFile {
            if ($this->awaitsVerification($locked)) {
                $locked->sha256 = $sha256;
                $locked->save();
            }

            return $locked;
        });
    }

    /** Turinys ne RAW: failas atmetamas. */
    public function reject(RawFile $raw, string $sha256): void
    {
        $this->locked($raw, function (RawFile $locked) use ($sha256): RawFile {
            if ($this->awaitsVerification($locked)) {
                $locked->sha256 = $sha256;
                $locked->uploaded_at = null;
                $locked->deleted_at = Carbon::now();
                $locked->save();
                Log::warning('RAW file refused: the content is not RAW.', ['raw' => $locked->id]);
            }

            return $locked;
        });
    }

    /**
     * Įkėlimas, kurio nuoroda baigė galioti iki $expiredBefore ir objektas neatsirado. Vėliau pasirinkus tą patį failą
     * pradedama iš naujo.
     */
    public function abandon(RawFile $raw, DateTimeInterface $expiredBefore): void
    {
        $this->locked($raw, function (RawFile $locked) use ($expiredBefore): RawFile {
            // Po užraktu dar kartą: nuoroda galėjo būti ką tik pratęsta.
            if ($this->isUploading($locked) && $locked->upload_expires_at->lessThan($expiredBefore)) {
                $locked->deleted_at = Carbon::now();
                $locked->save();
            }

            return $locked;
        });
    }

    /**
     * Transakcija su užrakinta eilute; ta pati užraktų tvarka kaip visur: pirma paskyra.
     *
     * @param  Closure(RawFile): RawFile  $change
     */
    private function locked(RawFile $raw, Closure $change): RawFile
    {
        return DB::transaction(function () use ($raw, $change): RawFile {
            Account::query()->lockForUpdate()->findOrFail($raw->album->account_id);

            return $change(RawFile::query()->lockForUpdate()->findOrFail($raw->id));
        });
    }

    private function awaitsVerification(RawFile $raw): bool
    {
        return $raw->uploaded_at !== null && $raw->deleted_at === null && $raw->sha256 === null;
    }

    private function isUploading(RawFile $raw): bool
    {
        return $raw->uploaded_at === null && $raw->deleted_at === null;
    }
}
