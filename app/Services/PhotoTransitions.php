<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Uploads\DeclaredFile;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Vienintelė vieta, kur keičiama nuotraukos būsena ir deleted_at (B-02, 0.4, 7 invariantas).
 *
 * uploading → processing arba failed. Tolesni perėjimai (ready, rejected) atsiras su apdorojimu (PR 3).
 * Iš saugyklos čia niekas netrinama: nepavykusio ar pakeisto failo objektas lieka (2 invariantas).
 */
final class PhotoTransitions
{
    public function __construct(private readonly OriginalStore $originals) {}

    /**
     * Nauja nuotrauka: eilutė būsenos „uploading“ su galutiniu, nebekeičiamu objekto raktu.
     */
    public function startUpload(Album $album, DeclaredFile $file, DateTimeInterface $expiresAt): Photo
    {
        $photo = new Photo;
        $photo->id = $photo->newUniqueId();
        $photo->album_id = $album->id;
        $photo->status = PhotoStatus::Uploading;
        $photo->original_key = Photo::originalKey($album, $photo->id);
        $photo->original_name = $file->name;
        $photo->bytes_declared = $file->size;
        $photo->upload_expires_at = Carbon::instance($expiresAt);
        $photo->save();

        return $photo;
    }

    /**
     * Tam pačiam failui išduota nauja nuoroda: šlavėjas lauks iki jos galiojimo pabaigos.
     */
    public function extendUpload(Photo $photo, DateTimeInterface $expiresAt): Photo
    {
        $photo->upload_expires_at = Carbon::instance($expiresAt);
        $photo->save();

        return $photo;
    }

    /**
     * Patikrina įkeltą objektą (D-027): jis yra, ne didesnis už leistiną ir jo dydis sutampa su deklaruotu.
     * Jei taip – nuotrauka pereina į „processing“, jei ne – į „failed“.
     * Kitų būsenų ir pažymėtų deleted_at nuotraukų neliečia, todėl kviesti galima kelis kartus.
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako; būsena tada nekeičiama
     */
    public function verifyUpload(Photo $photo): Photo
    {
        if ($photo->status !== PhotoStatus::Uploading || $photo->deleted_at !== null) {
            return $photo;
        }

        // Į saugyklą kreipiamasi prieš transakciją, kad tinklo užklausa nelaikytų užrakto.
        $actualBytes = $this->originals->size($photo->original_key);

        return DB::transaction(function () use ($photo, $actualBytes): Photo {
            // Paskyros eilutė užrakinama pirma (kaip ir UploadIntake::open): taip uploaded_seq
            // nesikartoja, o apimtis nesuskaičiuojama du kartus.
            $account = Account::query()->lockForUpdate()->findOrFail($photo->album->account_id);
            $locked = Photo::query()->lockForUpdate()->findOrFail($photo->id);

            if ($locked->status !== PhotoStatus::Uploading || $locked->deleted_at !== null) {
                return $locked;
            }

            $problem = $this->problemWith($locked, $actualBytes);

            if ($problem !== null) {
                $locked->status = PhotoStatus::Failed;
                $locked->save();

                Log::warning('Upload verification failed.', [
                    'photo' => $locked->id,
                    'problem' => $problem,
                    'bytes_declared' => $locked->bytes_declared,
                    'bytes_actual' => $actualBytes,
                ]);

                return $locked;
            }

            $locked->status = PhotoStatus::Processing;
            $locked->bytes = $actualBytes;
            $locked->uploaded_seq = (int) Photo::query()->where('album_id', $locked->album_id)->max('uploaded_seq') + 1;
            $locked->save();

            $account->increment('bytes_originals', (int) $actualBytes);

            $this->replaceSameName($locked, $account);

            return $locked;
        });
    }

    private function problemWith(Photo $photo, ?int $actualBytes): ?string
    {
        return match (true) {
            $actualBytes === null => 'missing',
            $actualBytes > (int) config('ftdsk.upload.max_file_bytes') => 'too_large',
            $actualBytes !== $photo->bytes_declared => 'size_mismatch',
            default => null,
        };
    }

    /**
     * Failas tuo pačiu vardu pakeičia ankstesnį (D-128): senosios eilutės pažymimos deleted_at,
     * jų objektai lieka saugykloje, o apimtis paskyroje sumažinama.
     */
    private function replaceSameName(Photo $accepted, Account $account): void
    {
        $previous = Photo::query()
            ->where('album_id', $accepted->album_id)
            ->where('original_name', $accepted->original_name)
            ->whereKeyNot($accepted->id)
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->get();

        foreach ($previous as $photo) {
            $photo->deleted_at = Carbon::now();
            $photo->save();

            if ($photo->status->isStored()) {
                $account->decrement('bytes_originals', (int) $photo->bytes);
            }
        }
    }
}
