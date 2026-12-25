<?php

namespace App\Services;

use App\Enums\Plan;
use App\Exceptions\QuotaExceeded;
use App\Jobs\VerifyRawFile;
use App\Models\Account;
use App\Models\Album;
use App\Models\RawFile;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Support\Limits;
use App\Uploads\RawName;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
    public function __construct(private readonly OriginalStore $originals, private readonly Quota $quota) {}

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

    /** Turinys patikrintas: įrašoma SHA-256; ji yra atsisiuntimo sąraše (RawFile::listing). */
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
     * Fotografas trina pasirinktus failus (Q-102): 14 dienų jie šiukšlinėje, vieta kvotoje atsilaisvina iškart.
     *
     * @param  list<string>  $ids
     * @return int kiek ištrinta
     */
    public function delete(Album $album, array $ids): int
    {
        return $this->inAccount($album, fn (): int => $this->markDeleted(
            RawFile::query()->where('album_id', $album->id)->whereIn('id', $ids), Carbon::now(),
        ));
    }

    /** Visi albumo RAW kartu su galerija: deleted_at lygus jos trashed_at. Kviečia AlbumTrash ir TrashPurger. */
    public function deleteWithAlbum(Album $album, Carbon $at): int
    {
        return $this->inAccount($album, fn (): int => $this->markDeleted(RawFile::query()->where('album_id', $album->id), $at));
    }

    /**
     * @param  list<string>  $ids
     * @return int kiek grąžinta; pasenę, ištrinti fiziškai ar niekada neįkelti praleidžiami; praėjus RAW terminui – 0
     *
     * @throws QuotaExceeded
     */
    public function restore(Album $album, array $ids): int
    {
        return $this->restoreFrom($album, RawFile::query()->inTrash()->whereIn('id', $ids));
    }

    /**
     * Kartu su galerija ištrinti failai grįžta kartu su ja, ir tie, kurie tada dar buvo keliami.
     *
     * @throws QuotaExceeded
     */
    public function restoreWithAlbum(Album $album, Carbon $at): int
    {
        // Atmestas dėl turinio (uploaded_at tuščias, sha256 yra) negrįžta; pasibaigus ftdsk+ negrąžinami ir nebaigti įkelti.
        $query = RawFile::query()->whereNull('purged_at')->where('deleted_at', $at);

        if (Limits::for($album->account)->rawQuotaBytes() > 0) {
            $query->where(fn (Builder $q) => $q->whereNotNull('uploaded_at')->orWhereNull('sha256'));
        } else {
            $query->whereNotNull('uploaded_at');
        }

        return $this->restoreFrom($album, $query);
    }

    /** Objektas jau ištrintas iš saugyklos (TrashPurger). */
    public function markPurged(RawFile $raw): void
    {
        RawFile::query()->whereKey($raw->id)->whereNotNull('deleted_at')->toBase()->update(['purged_at' => Carbon::now()]);
    }

    /**
     * Kam metas trinti pasibaigus ftdsk+ (D-354): gyvi failai paskyrų, kurių tarifas Free IR data praėjo (grįžusiai į
     * ftdsk+ data nieko nebereiškia). Šiukšlinėje esantys čia nepatenka – jiems lieka jų 14 dienų. Užblokuotos galerijos
     * neliečiamos. Sąlyga – čia, raudonoje zonoje: ji sprendžia, kas bus negrįžtamai ištrinta.
     *
     * @return Builder<RawFile>
     */
    public function expired(): Builder
    {
        return RawFile::query()->whereNull('purged_at')->whereNull('deleted_at')
            ->whereHas('album', fn (Builder $album) => $album->whereNull('blocked_at')
                ->whereHas('account', fn (Builder $account) => $account->where('plan', Plan::Free)
                    ->where('raw_erase_after', '<=', Carbon::now())));
    }

    /**
     * Trina vieną iš expired(): po paskyros užraktu dar kartą patikrinama, ar vis dar metas –
     * tarifas galėjo būti ką tik grąžintas. $erase ištrina objektą (TrashPurger); klaida palieka eilutę kaip buvo.
     *
     * @param  Closure(RawFile): void  $erase
     * @return bool ar ištrinta
     */
    public function eraseExpired(RawFile $raw, Closure $erase): bool
    {
        return DB::transaction(function () use ($raw, $erase): bool {
            Account::query()->lockForUpdate()->findOrFail($raw->album->account_id);
            $locked = $this->expired()->lockForUpdate()->find($raw->id);

            if ($locked === null) {
                return false;
            }

            $erase($locked);
            $locked->deleted_at = Carbon::now();
            $locked->purged_at = Carbon::now();
            $locked->save();

            return true;
        });
    }

    /**
     * @param  Builder<RawFile>  $query
     */
    private function markDeleted(Builder $query, Carbon $at): int
    {
        $files = $query->whereNull('deleted_at')->lockForUpdate()->get();

        foreach ($files as $raw) {
            $raw->deleted_at = $at;
            $raw->save();
        }

        return $files->count();
    }

    /**
     * Netelpant į limitą negrąžinamas nė vienas. Pasibaigus ftdsk+ (limitas 0) tai, kas jau buvo laikoma, grąžinama, kol
     * nepraėjo (ar tuoj nebaigiasi, Account::rawErasureIsDue) ir atidėtas RAW terminas: tada failai lieka šiukšlinėje iki savo 14 dienų pabaigos.
     *
     * @param  Builder<RawFile>  $query
     *
     * @throws QuotaExceeded
     */
    private function restoreFrom(Album $album, Builder $query): int
    {
        return $this->inAccount($album, function (Account $account) use ($album, $query): int {
            $files = $query->where('album_id', $album->id)->lockForUpdate()->get();

            $limits = Limits::for($account);
            $limit = $limits->rawQuotaBytes() > 0 ? null : $limits->rawRestoreLimitBytes();
            $this->quota->assertRawFits(
                $account,
                (int) $files->sum(fn (RawFile $raw) => $raw->bytes ?? $raw->bytes_declared),
                $limit,
            );

            // Pasibaigus ftdsk+ terminas galėjo praeiti, kol failas buvo šiukšlinėje: atkurtas lieka tiek, kiek truktų
            // šiukšlinėje, bet ne ilgiau nei Account::raw_erase_limit (D-413).
            if ($files->isNotEmpty()) {
                $account->postponeRawErasureForRestored();

                if ($account->rawErasureIsDue()) {
                    return 0;
                }
            }

            $this->freeNames($album, $files);

            foreach ($files as $raw) {
                $raw->deleted_at = null;
                $raw->save();
            }

            return $files->count();
        });
    }

    /**
     * Grąžinamas failas negauna gyvo failo vardo: kol jis buvo šiukšlinėje, tuo vardu galėjo būti įkeltas kitas.
     * .xmp gauna tą patį numerį kaip jo kadras. Objekto raktas nesikeičia.
     *
     * @param  Collection<int, RawFile>  $files
     */
    private function freeNames(Album $album, Collection $files): void
    {
        $taken = $album->rawFiles()->whereNull('deleted_at')->pluck('original_name')
            ->mapWithKeys(fn (string $name): array => [mb_strtolower($name) => true])->all();
        $numbers = [];

        // Pirma kadrai, paskui .xmp: numerį parenka kadras.
        foreach ($files->sortBy(fn (RawFile $raw): bool => RawName::isSidecar($raw->original_name)) as $raw) {
            $stem = mb_strtolower(RawName::stem($raw->original_name));
            $number = $numbers[$stem] ?? 1;
            $name = RawName::numbered($raw->original_name, $number);

            for ($next = 2; isset($taken[mb_strtolower($name)]); $next++) {
                $number = $next;
                $name = RawName::numbered($raw->original_name, $number);
            }

            $numbers[$stem] = $number;
            $taken[mb_strtolower($name)] = true;
            $raw->original_name = $name;
        }
    }

    /**
     * Transakcija su užrakinta paskyra.
     *
     * @param  Closure(Account): int  $change
     */
    private function inAccount(Album $album, Closure $change): int
    {
        return DB::transaction(fn (): int => $change(Account::query()->lockForUpdate()->findOrFail($album->account_id)));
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
