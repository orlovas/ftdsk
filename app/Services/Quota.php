<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Exceptions\QuotaExceeded;
use App\Models\Account;
use App\Models\Photo;

/**
 * Paskyros originalų apimtis ir riba (D-006, D-026): kiek užimta ir ar telpa nauji failai. Pačią ribą (tarifo skaičius arba
 * paskyros sutartą) sako Limits. Rizikos zonoje: klaida čia – arba nemokamas neribotas saugojimas, arba fotografas be galimybės įkelti.
 */
final class Quota
{
    /**
     * Riba baitais kartu su leidžiama paklaida arba null, jei tarifas be ribos.
     */
    public function limitBytes(Account $account): ?int
    {
        return match ($account->plan) {
            Plan::Free => (int) config('ftdsk.quota.free_bytes') + (int) config('ftdsk.quota.free_tolerance_bytes'),
            Plan::Plus => null,
        };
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
}
