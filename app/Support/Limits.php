<?php

namespace App\Support;

use App\Enums\Plan;
use App\Models\Account;

/**
 * Vienintelė vieta, kuri sako, kiek paskyra gali (D-326): originalų apimtis, vieno failo dydis, įrenginių skaičius,
 * RAW apimtis (D-352).
 *
 * Tarifo skaičiai – `config/ftdsk.php` (quota, upload.max_file_bytes, device.max_per_account ir max_per_account_plus, raw.quota_bytes). Paskyros
 * stulpelis (`quota_bytes`, `max_file_bytes`, `max_devices`, `raw_quota_bytes`), jei užpildytas, tarifo skaičių pakeičia: operatorius gali sutarti kitaip
 * su konkrečiu fotografu, nekeisdamas tarifo visiems. Stulpelio reikšmė – tiksli: ir tikrinama, ir rodoma.
 *
 * Ne mažiau svarbu: niekur kitur šių config raktų neskaitome (tests/Architecture/LimitsTest.php,
 * RAW – RawLimitsTest.php).
 */
final class Limits
{
    private function __construct(
        private readonly ?int $quotaBytes,
        private readonly ?int $quotaShownBytes,
        private readonly ?int $storedBytes,
        private readonly int $maxFileBytes,
        private readonly int $maxDevices,
        private readonly int $rawQuotaBytes,
        private readonly int $rawRestoreLimitBytes,
    ) {}

    public static function for(Account $account): self
    {
        $plan = $account->effectivePlan();
        $tariff = self::forPlan($plan);
        $plusRawQuota = self::forPlan(Plan::Plus)->rawQuotaBytes();
        $shown = $account->quota_bytes ?? $tariff->quotaShownBytes;

        return new self(
            $account->quota_bytes ?? $tariff->quotaBytes,
            $shown,
            $plan === Plan::Free ? self::storedFor((int) $shown) : null,
            $account->max_file_bytes ?? $tariff->maxFileBytes,
            $account->max_devices ?? $tariff->maxDevices,
            // Sutarta RAW riba galioja tik ftdsk+: pasibaigus planui ji RAW neatveria.
            $plan === Plan::Plus ? $account->raw_quota_bytes ?? $tariff->rawQuotaBytes : 0,
            $account->raw_quota_bytes ?? $plusRawQuota,
        );
    }

    /**
     * Tarifo skaičiai be paskyros ypatumų: pirmam lankytojui (lendingas), kol paskyros dar nėra.
     */
    public static function forPlan(Plan $plan): self
    {
        $free = (int) config('ftdsk.quota.free_bytes');
        $rawQuota = (int) config('ftdsk.raw.quota_bytes');

        return new self(
            $plan === Plan::Free ? $free + (int) config('ftdsk.quota.free_tolerance_bytes') : null,
            $plan === Plan::Free ? $free : null,
            $plan === Plan::Free ? self::storedFor($free) : null,
            (int) config('ftdsk.upload.max_file_bytes'),
            (int) config($plan === Plan::Plus ? 'ftdsk.device.max_per_account_plus' : 'ftdsk.device.max_per_account'),
            $plan === Plan::Plus ? $rawQuota : 0,
            $rawQuota,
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

    /**
     * Kiek paskyra gali užimti kartu su šiukšline ir netinkamais failais, arba null (ftdsk+): ribojama tik Free.
     */
    public function storedBytes(): ?int
    {
        return $this->storedBytes;
    }

    public function maxFileBytes(): int
    {
        return $this->maxFileBytes;
    }

    public function maxDevices(): int
    {
        return $this->maxDevices;
    }

    /**
     * Kiek RAW paskyra gali laikyti; 0 – RAW neįeina į tarifą.
     */
    public function rawQuotaBytes(): int
    {
        return $this->rawQuotaBytes;
    }

    /**
     * Kiek aktyvių Lightroom tokenų (L7). Vienodai visiems tarifams: paskyros pakaitalo nėra.
     */
    public function maxApiTokens(): int
    {
        return (int) config('ftdsk.api.max_tokens');
    }

    /**
     * Riba atkuriant iš šiukšlinės pasibaigus ftdsk+: ne daugiau nei ftdsk+ kvota ar sutarta paskyros riba.
     */
    public function rawRestoreLimitBytes(): int
    {
        return $this->rawRestoreLimitBytes;
    }

    private static function storedFor(int $shownBytes): int
    {
        return $shownBytes * (int) config('ftdsk.quota.stored_factor');
    }
}
