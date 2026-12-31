<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Exceptions\QuotaExceeded;
use App\Models\Account;
use App\Models\Photo;
use App\Models\RawFile;
use App\Support\Limits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Paskyros originalų apimtis ir riba (D-006, D-026): kiek užimta ir ar telpa nauji failai. RAW skaičiuojami atskirai (D-352).
 * Rizikos zonoje: klaida čia – arba nemokamas neribotas saugojimas, arba fotografas be galimybės įkelti.
 */
final class Quota
{
    /**
     * Riba baitais kartu su leidžiama paklaida arba null, jei tarifas be ribos.
     */
    public function limitBytes(Account $account): ?int
    {
        return Limits::for($account)->quotaBytes();
    }

    /**
     * Riba, kurią rodome fotografui („iš 15 GB“): be paklaidos; null – neribota.
     */
    public function shownLimitBytes(Account $account): ?int
    {
        return Limits::for($account)->quotaShownBytes();
    }

    /**
     * Užimta: priimti originalai ir tai, kas šiuo metu keliama (pagal deklaruotus dydžius).
     */
    public function usedBytes(Account $account): int
    {
        $uploading = Photo::query()
            ->whereNull('deleted_at')
            ->where('status', PhotoStatus::Uploading)
            ->whereIn('album_id', $account->albums()->select('id'))
            ->sum('bytes_declared');

        return $account->bytes_originals + (int) $uploading;
    }

    /**
     * @throws QuotaExceeded
     */
    public function assertFits(Account $account, int $newBytes): void
    {
        $limit = $this->limitBytes($account);

        if ($limit === null || $newBytes === 0) {
            return;
        }

        $used = $this->usedBytes($account);

        if ($used + $newBytes > $limit) {
            throw new QuotaExceeded($limit, $used, $newBytes);
        }
    }

    /**
     * Nauji failai: ir į paskyros ribą, ir į visą vietą kartu su šiukšline. Atkuriant iš šiukšlinės tinka assertFits():
     * grąžinama nuotrauka vietos saugykloje nepadaugina.
     *
     * @throws QuotaExceeded
     */
    public function assertUploadFits(Account $account, int $newBytes): void
    {
        $this->assertFits($account, $newBytes);

        $limit = Limits::for($account)->storedBytes();

        if ($limit === null || $newBytes === 0) {
            return;
        }

        $stored = $this->storedBytes($account);

        if ($stored + $newBytes > $limit) {
            throw new QuotaExceeded($limit, $stored, $newBytes, withTrash: true);
        }
    }

    /**
     * Viskas, kas dar guli saugykloje: nuotraukos, keliami failai, šiukšlinė, nepavykę ir netinkami. Šiukšlinė – tik iki
     * termino: jei fizinis trynimas išjungtas ar vėluoja, fotografas dėl to vietos neturi netekti.
     */
    private function storedBytes(Account $account): int
    {
        return (int) Photo::query()
            ->whereIn('album_id', $account->albums()->select('id'))
            ->whereNull('purged_at')
            ->where(fn (Builder $kept) => $kept->whereNull('deleted_at')->orWhere('deleted_at', '>', Photo::trashTermEnd()))
            // Be „bytes“ ir jau nekeliamas – failas saugyklos nepasiekė. Priimto failo dydis lygus deklaruotam (verifyUpload).
            ->where(fn (Builder $arrived) => $arrived->whereNotNull('bytes')->orWhere('status', PhotoStatus::Uploading))
            ->sum('bytes_declared');
    }

    /**
     * Užimta RAW: visi neištrinti failai, priimtų – tikras dydis, keliamų – deklaruotas.
     */
    public function rawUsedBytes(Account $account): int
    {
        return (int) RawFile::query()
            ->whereNull('deleted_at')
            ->whereIn('album_id', $account->albums()->select('id'))
            ->sum(DB::raw('coalesce(bytes, bytes_declared)'));
    }

    /**
     * Kviesti transakcijoje, užrakinus paskyros eilutę (lockForUpdate): kitaip dvi porcijos kartu peržengtų ribą.
     * Kai naujos vietos neprašoma (tęsiamas pradėtas įkėlimas), praeina ir virš ribos.
     *
     * @throws QuotaExceeded
     */
    public function assertRawFits(Account $account, int $newBytes, ?int $limit = null): void
    {
        if ($newBytes === 0) {
            return;
        }

        $limit ??= Limits::for($account)->rawQuotaBytes();
        $used = $this->rawUsedBytes($account);

        if ($used + $newBytes > $limit) {
            throw new QuotaExceeded($limit, $used, $newBytes, raw: true);
        }
    }
}
