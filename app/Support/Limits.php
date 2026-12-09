<?php

namespace App\Support;

use App\Enums\Plan;
use App\Models\Account;

/**
 * Vienintelė vieta, kuri sako, kiek paskyra gali (D-326): originalų apimtis, vieno failo dydis, įrenginių skaičius.
 *
 * Tarifo skaičiai – `config/ftdsk.php` (quota, upload.max_file_bytes, device.max_per_account). Paskyros stulpelis
 * (`quota_bytes`, `max_file_bytes`, `max_devices`), jei užpildytas, tarifo skaičių pakeičia: operatorius gali sutarti kitaip
 * su konkrečiu fotografu, nekeisdamas tarifo visiems. Stulpelio reikšmė – tiksli: ir tikrinama, ir rodoma.
 *
 * Ne mažiau svarbu: niekur kitur šių config raktų neskaitome (tests/Architecture/LimitsTest.php).
 */
final class Limits
{
    private function __construct(
        private readonly ?int $quotaBytes,
        private readonly ?int $quotaShownBytes,
        private readonly int $maxFileBytes,
        private readonly int $maxDevices,
    ) {}

    public static function for(Account $account): self
    {
        $tariff = self::forPlan($account->effectivePlan());

        return new self(
            $account->quota_bytes ?? $tariff->quotaBytes,
            $account->quota_bytes ?? $tariff->quotaShownBytes,
            $account->max_file_bytes ?? $tariff->maxFileBytes,
            $account->max_devices ?? $tariff->maxDevices,
        );
    }

    /**
     * Tarifo skaičiai be paskyros ypatumų: pirmam lankytojui (lendingas), kol paskyros dar nėra.
     */
    public static function forPlan(Plan $plan): self
    {
        $free = (int) config('ftdsk.quota.free_bytes');

        return new self(
            $plan === Plan::Free ? $free + (int) config('ftdsk.quota.free_tolerance_bytes') : null,
            $plan === Plan::Free ? $free : null,
            (int) config('ftdsk.upload.max_file_bytes'),
            (int) config('ftdsk.device.max_per_account'),
        );
    }

    /**
     * Riba, pagal kurią atmetami nauji failai (Free – kartu su paklaida), arba null, jei apimtis neribojama.
     */
    public function quotaBytes(): ?int
    {
        return $this->quotaBytes;
    }

    /**
     * Riba, kurią matys žmogus („iš 15 GB“), be paklaidos, arba null.
     */
    public function quotaShownBytes(): ?int
    {
        return $this->quotaShownBytes;
    }

    public function maxFileBytes(): int
    {
        return $this->maxFileBytes;
    }

    public function maxDevices(): int
    {
        return $this->maxDevices;
    }
}
