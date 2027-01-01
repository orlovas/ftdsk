<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Exceptions\QuotaExceeded;
use App\Jobs\ProcessPhoto;
use App\Media\MediaRegistry;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Preview;
use App\Processing\ProcessingResult;
use App\Processing\StoredPreview;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Support\Limits;
use App\Uploads\DeclaredFile;
use App\Zip\ArchiveNames;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Vienintelė vieta, kur keičiama nuotraukos būsena ir deleted_at (B-02, 0.4, 7 invariantas).
 *
 * Čia pat rašomas archived_at (markArchived): jis nėra būsena, bet taip pat turi vieną vietą.
 *
 * uploading → processing arba failed; processing → ready, failed arba rejected (apdorojimas, D-029);
 * failed → processing tik ranka (retryFailed) ir tik nepavykusiam apdorojimui, ne įkėlimui.
 * Į „processing“ nuotrauka pereina čia ir čia pat pastatoma apdorojimo užduotis: tuo keliu eina ir naršyklės
 * patvirtinimas, ir šlavėjas. Iš saugyklos čia niekas netrinama: nepavykusio ar pakeisto failo objektas lieka
 * (2 invariantas).
 *
 * Paskyros apimtis (bytes_originals) lygi priimtų originalų sumai, t. y. nuotraukų būsenose processing ir ready.
 * Todėl priėmimas ją padidina, o perėjimas į failed ar rejected sumažina: objektas saugykloje lieka, bet fotografui
 * neberodomas ir šios apimties neberiboja. Free ribą kartu su šiukšline (Quota::assertUploadFits) jis tebeužima.
 */
final class PhotoTransitions
{
    public function __construct(
        private readonly OriginalStore $originals,
        private readonly MediaRegistry $media,
        private readonly Quota $quota,
        private readonly GuestMarks $marks,
    ) {}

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
        // UploadIntake jau atmetė neregistruotus plėtinius; kitu atveju lieka numatytasis „image“ (kaip stulpelio numatytoji).
        $photo->kind = $this->media->forExtension($file->extension())->kind ?? $photo->kind;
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

            $problem = $this->problemWith($locked, $actualBytes, $account);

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

            // Po transakcijos: užduotis neturi startuoti anksčiau, nei eilutė tampa matoma.
            ProcessPhoto::dispatch($locked->id)->afterCommit();

            return $locked;
        });
    }

    /**
     * uploading → failed, kai saugykloje tuo raktu yra kitas turinys, nei kėlė naršyklė (S1b). Raktas ir objektas
     * nekeičiami; kitas to paties failo įkėlimas gauna naują eilutę ir naują raktą, o priimtas jis šią eilutę pakeičia
     * kaip bet kurią to paties vardo (replaceSameName). Jau priimtos nuotraukos neliečia.
     */
    public function refuseForeignContent(Photo $photo): Photo
    {
        return DB::transaction(function () use ($photo): Photo {
            // Ta pati eilių tvarka kaip verifyUpload: pirma paskyra, paskui nuotrauka.
            Account::query()->lockForUpdate()->findOrFail($photo->album->account_id);
            $locked = Photo::query()->lockForUpdate()->findOrFail($photo->id);

            if ($locked->status !== PhotoStatus::Uploading || $locked->deleted_at !== null) {
                return $locked;
            }

            $locked->status = PhotoStatus::Failed;
            $locked->save();

            Log::warning('Upload refused: the stored object has other content.', ['photo' => $locked->id]);

            return $locked;
        });
    }

    /**
     * processing → ready: hash, matmenys, vidutinė spalva ir variantų eilutės įrašomos vienoje transakcijoje,
     * todėl „ready“ visada reiškia, kad visi variantai yra. Kitų būsenų ir pažymėtų deleted_at nuotraukų neliečia.
     */
    public function markReady(Photo $photo, ProcessingResult $result): Photo
    {
        return $this->finishProcessing($photo, function (Photo $locked) use ($result): void {
            $locked->status = PhotoStatus::Ready;
            $locked->crc32 = $result->crc32;
            $locked->sha256 = $result->sha256;
            $locked->width = $result->width;
            $locked->height = $result->height;
            $locked->avg_color = $result->avgColor;
            $locked->taken_at = $result->takenAt === null ? null : Carbon::parse($result->takenAt);
            $locked->save();

            foreach ($result->previews as $stored) {
                $preview = new Preview;
                $preview->photo_id = $locked->id;
                $preview->variant = $stored->variant;
                $preview->key = $stored->key;
                $preview->bytes = $stored->bytes;
                $preview->save();
            }
        });
    }

    /**
     * Trūkstamas variantas jau paruoštai nuotraukai (D-283: web size po apdorojimo). Būsena ir updated_at nesikeičia
     * (nuo updated_at priklauso Album::settled()). Tik „ready“, nepažymėtai deleted_at ir tik jei tokio varianto dar nėra.
     *
     * @return bool ar eilutė įrašyta (false – nuotrauka nebetinka arba variantą jau įrašė kita užduotis)
     */
    public function addPreview(Photo $photo, StoredPreview $stored): bool
    {
        return DB::transaction(function () use ($photo, $stored): bool {
            $locked = Photo::query()->lockForUpdate()->findOrFail($photo->id);

            if ($locked->status !== PhotoStatus::Ready || $locked->deleted_at !== null
                || Preview::query()->where('photo_id', $locked->id)->where('variant', $stored->variant)->exists()) {
                return false;
            }

            $preview = new Preview;
            $preview->photo_id = $locked->id;
            $preview->variant = $stored->variant;
            $preview->key = $stored->key;
            $preview->bytes = $stored->bytes;
            $preview->save();

            return true;
        });
    }

    /**
     * Antra kopija patikrinta: įrašomas archived_at (3 invariantas) – vienintelė vieta, kur jis rašomas. Būsena nesikeičia.
     * $sha256 – ta suma, su kuria kopija sutapo; jei nuotraukos suma duomenų bazėje per tą laiką pasikeitė, žyma
     * nededama. Dedama ir pažymėtai deleted_at nuotraukai: kopija tikrai yra, o deleted_at objekto neliečia (2 invariantas).
     * Jau pažymėtos nuotraukos žyma nekeičiama, todėl kviesti galima kelis kartus. updated_at nekeičiamas.
     */
    public function markArchived(Photo $photo, string $sha256): Photo
    {
        return DB::transaction(function () use ($photo, $sha256): Photo {
            $locked = Photo::query()->lockForUpdate()->findOrFail($photo->id);

            if ($locked->status !== PhotoStatus::Ready || $locked->archived_at !== null || $locked->sha256 !== $sha256) {
                return $locked;
            }

            // updated_at nekeičiamas: nuo jo priklauso Album::settled() (albumo „nurimimas“, skelbimas ir ZIP). Kopijavimas
            // fone neturi atidėti nei skelbimo, nei ZIP sudarymo.
            $locked->archived_at = Carbon::now();
            $locked->timestamps = false;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Fotografas ištrina nuotraukas (F2): pažymimos deleted_at, apimtis paskyroje sumažinama, objektai saugykloje lieka
     * (2 invariantas). Kito albumo ar jau ištrintos nuotraukos praleidžiamos, todėl kviesti galima kelis kartus.
     * Pasirinktas viršelis nekeičiamas: kol nuotraukos nėra, rodoma pirmoji (Album::coverAmong).
     *
     * @param  list<string>  $ids
     * @return int kiek ištrinta
     */
    public function delete(Album $album, array $ids): int
    {
        return DB::transaction(function () use ($album, $ids): int {
            // Ta pati eilių tvarka kaip verifyUpload: pirma paskyra, paskui nuotraukos.
            $account = Account::query()->lockForUpdate()->findOrFail($album->account_id);
            $photos = Photo::query()
                ->where('album_id', $album->id)
                ->whereIn('id', $ids)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->get();

            $this->markDeleted($photos, $account);

            return $photos->count();
        });
    }

    /**
     * Netinkami failai (rejected: ne nuotrauka, kartoti nėra prasmės) po termino keliauja į šiukšlinę: iš ten juos ištrina
     * TrashPurger (2 invariantas). Fotografui šiukšlinėje jie nerodomi ir neatkuriami. Apimties nekeičia: ji grąžinta jau
     * atmetant.
     *
     * @return int kiek perkelta
     */
    public function discardRejected(Album $album, Carbon $unchangedSince): int
    {
        return DB::transaction(function () use ($album, $unchangedSince): int {
            // Ta pati eilių tvarka kaip verifyUpload: pirma paskyra, paskui nuotraukos.
            $account = Account::query()->lockForUpdate()->findOrFail($album->account_id);
            $photos = Photo::query()->rejectedSince($unchangedSince)->where('album_id', $album->id)->lockForUpdate()->get();

            $this->markDeleted($photos, $account);

            return $photos->count();
        });
    }

    /**
     * Visos albumo nuotraukos kartu su galerija (F3): deleted_at lygus albumo trashed_at, todėl atkuriant galeriją
     * grįžta tik jos, o anksčiau po vieną ištrintos lieka šiukšlinėje. Kviečiama AlbumTrash transakcijoje.
     */
    public function deleteWithAlbum(Album $album, Carbon $at): void
    {
        DB::transaction(function () use ($album, $at): void {
            $account = Account::query()->lockForUpdate()->findOrFail($album->account_id);
            $photos = Photo::query()->where('album_id', $album->id)->whereNull('deleted_at')->lockForUpdate()->get();

            $this->markDeleted($photos, $account, $at);
        });
    }

    /**
     * Grąžina iš šiukšlinės (D-358) po vieną pasirinktas priimtas nuotraukas. Netelpant į limitą negrąžinama nė viena.
     * Kito albumo, neištrintos, pasenusios ar fiziškai ištrintos praleidžiamos.
     *
     * @param  list<string>  $ids
     * @return int kiek grąžinta
     *
     * @throws QuotaExceeded
     */
    public function restore(Album $album, array $ids): int
    {
        return $this->restoreFrom($album, Photo::query()->inTrash()->whereIn('id', $ids)
            ->whereIn('status', [PhotoStatus::Processing, PhotoStatus::Ready]));
    }

    /**
     * Kartu su galerija ištrintos nuotraukos (deleteWithAlbum) grįžta kartu su ja.
     *
     * @throws QuotaExceeded
     */
    public function restoreWithAlbum(Album $album, Carbon $at): int
    {
        return $this->restoreFrom($album, Photo::query()->whereNull('purged_at')->where('deleted_at', $at));
    }

    /**
     * Objektai jau ištrinti iš visų saugyklų (TrashPurger). updated_at nekeičiamas.
     */
    public function markPurged(Photo $photo): void
    {
        Photo::query()->whereKey($photo->id)->whereNotNull('deleted_at')->toBase()->update(['purged_at' => Carbon::now()]);
    }

    /**
     * processing → rejected: failas nėra JPEG, HEIC, PNG ar TIFF (D-029, 1 žingsnis). Kartoti nėra prasmės.
     */
    public function reject(Photo $photo, string $reason): Photo
    {
        return $this->finishProcessing($photo, function (Photo $locked, Account $account) use ($reason): void {
            $locked->status = PhotoStatus::Rejected;
            $locked->save();

            $account->decrement('bytes_originals', (int) $locked->bytes);

            Log::warning('Photo rejected.', ['photo' => $locked->id, 'original_key' => $locked->original_key, 'reason' => $reason]);
        });
    }

    /**
     * processing → failed: visi bandymai išnaudoti (D-029). Kitos albumo nuotraukos tuo nesustabdomos.
     */
    public function failProcessing(Photo $photo, string $reason): Photo
    {
        return $this->finishProcessing($photo, function (Photo $locked, Account $account) use ($reason): void {
            $locked->status = PhotoStatus::Failed;
            $locked->save();

            $account->decrement('bytes_originals', (int) $locked->bytes);

            Log::error('Photo processing failed.', ['photo' => $locked->id, 'original_key' => $locked->original_key, 'reason' => $reason]);
        });
    }

    /**
     * failed → processing: rankinis pakartojimas (ftdsk:process-pending --failed), tik nuotraukoms, kurios nepavyko
     * apdorojant. Vieta kvotoje grąžinama, kaip buvo prieš nesėkmę, ir kvota dėl to gali būti viršyta: failas
     * saugykloje jau yra. Kitų būsenų ir nepavykusių įkėlimų neliečia.
     */
    public function retryFailed(Photo $photo): Photo
    {
        return DB::transaction(function () use ($photo): Photo {
            $account = Account::query()->lockForUpdate()->findOrFail($photo->album->account_id);
            $locked = Photo::query()->lockForUpdate()->findOrFail($photo->id);

            // bytes nustatomas tik priėmus failą (verifyUpload). Be jo „failed“ yra nepavykęs įkėlimas, o ne
            // apdorojimas: failo saugykloje nėra arba jis kito dydžio, jį reikia įkelti iš naujo.
            if ($locked->status !== PhotoStatus::Failed || $locked->deleted_at !== null || $locked->bytes === null) {
                return $locked;
            }

            $locked->status = PhotoStatus::Processing;
            $locked->save();

            $account->increment('bytes_originals', (int) $locked->bytes);

            ProcessPhoto::dispatch($locked->id)->afterCommit();

            return $locked;
        });
    }

    /**
     * @param  Closure(Photo, Account): void  $apply
     */
    private function finishProcessing(Photo $photo, Closure $apply): Photo
    {
        return DB::transaction(function () use ($photo, $apply): Photo {
            // Ta pati eilių tvarka kaip verifyUpload: pirma paskyra, paskui nuotrauka.
            $account = Account::query()->lockForUpdate()->findOrFail($photo->album->account_id);
            $locked = Photo::query()->lockForUpdate()->findOrFail($photo->id);

            if ($locked->status !== PhotoStatus::Processing || $locked->deleted_at !== null) {
                return $locked;
            }

            $apply($locked, $account);

            return $locked;
        });
    }

    /**
     * @param  Builder<Photo>  $query  ką grąžinti (ribojama šiuo albumu)
     *
     * @throws QuotaExceeded
     */
    private function restoreFrom(Album $album, Builder $query): int
    {
        return DB::transaction(function () use ($album, $query): int {
            $account = Account::query()->lockForUpdate()->findOrFail($album->account_id);
            $photos = $query->where('album_id', $album->id)->lockForUpdate()->get();

            $stored = (int) $photos->filter(fn (Photo $photo) => $photo->status->isStored())->sum('bytes');
            $uploading = (int) $photos->where('status', PhotoStatus::Uploading)->sum('bytes_declared');
            $this->quota->assertFits($account, $stored + $uploading);

            $this->freeNames($album, $photos);

            foreach ($photos as $photo) {
                $photo->deleted_at = null;
                $photo->save();
            }

            if ($stored > 0) {
                $account->increment('bytes_originals', $stored);
            }

            return $photos->count();
        });
    }

    /**
     * Grąžinama nuotrauka negauna gyvos vardo: kol ji buvo šiukšlinėje, tuo vardu galėjo būti įkelta kita (D-128), o dvi
     * gyvos tuo pačiu vardu ZIP faile perrašytų viena kitą. Numeris – kaip „palikti abi“ (D-357).
     *
     * @param  EloquentCollection<int, Photo>  $photos  dar su deleted_at
     */
    private function freeNames(Album $album, EloquentCollection $photos): void
    {
        // Atmesta (Rejected) niekada netaps matoma, todėl vardo neužima.
        $taken = Photo::query()->where('album_id', $album->id)->whereNull('deleted_at')
            ->where('status', '!=', PhotoStatus::Rejected)->pluck('original_name')->flip();

        // Naujausia versija pirma: jei visos grįžta į laisvą vardą, jį gauna ji.
        foreach ($photos->sortByDesc('uploaded_seq') as $photo) {
            $name = $photo->original_name;

            for ($number = 2; $taken->has($name); $number++) {
                $name = ArchiveNames::numbered($photo->original_name, $number);
            }

            $taken->put($name, true);
            $photo->original_name = $name;
        }
    }

    /**
     * Vienintelė vieta, kuri deda deleted_at ir grąžina vietą kvotai. Eilutės jau užrakintos kviečiančiojo transakcijoje.
     *
     * @param  EloquentCollection<int, Photo>  $photos  dar be deleted_at
     */
    private function markDeleted(EloquentCollection $photos, Account $account, ?Carbon $at = null): void
    {
        foreach ($photos as $photo) {
            $photo->deleted_at = $at ?? Carbon::now();
            $photo->save();

            if ($photo->status->isStored()) {
                $account->decrement('bytes_originals', (int) $photo->bytes);
            }
        }
    }

    private function problemWith(Photo $photo, ?int $actualBytes, Account $account): ?string
    {
        return match (true) {
            $actualBytes === null => 'missing',
            $actualBytes > $this->media->get($photo->kind)->fileLimit(Limits::for($account)->maxFileBytes()) => 'too_large',
            $actualBytes !== $photo->bytes_declared => 'size_mismatch',
            default => null,
        };
    }

    /**
     * Failas tuo pačiu vardu pakeičia ankstesnį (D-128): senosios eilutės pažymimos deleted_at,
     * jų objektai lieka saugykloje, o apimtis paskyroje sumažinama. Svečių širdelės pereina į naują eilutę.
     * Jei viena jų buvo pasirinkta albumo viršeliu, pasirinkimas pereina į naują eilutę: kadras lieka viršeliu, kai naujoji versija bus apdorota.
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

        // Rankinė vieta pereina naujai versijai (D-367): pakeistas failas lieka ten pat.
        $position = $previous->first(fn (Photo $photo) => $photo->position !== null)?->position;

        // Ir skyrius, į kurį sena versija buvo perkelta.
        $section = $previous->first(fn (Photo $photo) => $photo->section !== null)?->section;

        if ($position !== null || $section !== null) {
            $accepted->position = $position;
            $accepted->section = $section;
            $accepted->save();
        }

        $this->markDeleted($previous, $account);

        // Pasirinktas viršelis (ir atskiras telefonui) lieka naujai versijai; kadrai nesikeičia.
        foreach (['cover_photo_id', 'cover_phone_photo_id'] as $column) {
            Album::query()
                ->whereKey($accepted->album_id)
                ->whereIn($column, $previous->modelKeys())
                ->update([$column => $accepted->id]);
        }

        // Svečių širdelės lieka ant kadro, ne ant senos versijos (F6).
        $this->marks->transfer($previous->modelKeys(), $accepted->id);
    }
}
