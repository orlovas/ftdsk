<?php

namespace App\Support;

use App\Enums\Plan;
use App\Models\Account;
use Illuminate\Support\Carbon;

/**
 * Kada paskyra gali pirkti ftdsk+ ir kada nuskaičiuojami pirmi pinigai (B10, D-464).
 *
 * - Galiojantis tarifas Free (taip pat pasibaigęs ftdsk+, net jei ftdsk:expire-plans dar nepaleista) – pirkti iš karto.
 * - ftdsk+ be pabaigos (plan_until null, sutarta ranka) – pirkti nėra ko.
 * - ftdsk+ su pabaiga toliau nei ftdsk.billing.window_days – mygtuko nėra iki window_days prieš pabaigą.
 * - Lange: kortelė dabar, pinigai plan_until dieną (Stripe trial_end). Stripe Checkout reikalauja trial_end bent
 *   trial_end_min_hours į priekį; sesija gyvena checkout_session_minutes, todėl tiek pridedama atsargai.
 * - Arčiau nei tas minimumas – pinigai iš karto, laikotarpis nuo plan_until (užduotis C, B10 tikslinimas).
 *
 * Ar paskyra jau turi aktyvią prenumeratą, čia nesprendžiama: tai stulpelis iš billing-schema (laukia „taip“).
 */
final class PurchaseWindow
{
    public static function forAccount(Account $account): PurchaseStart
    {
        if ($account->effectivePlan() === Plan::Free) {
            return PurchaseStart::immediately();
        }

        $until = $account->plan_until;

        if ($until === null) {
            return PurchaseStart::never();
        }

        $now = Carbon::now();
        $opensAt = $until->copy()->subDays((int) config('ftdsk.billing.window_days'));

        if ($now->isBefore($opensAt)) {
            return PurchaseStart::opensAt($opensAt);
        }

        $shortestTrialEnd = $now->copy()
            ->addHours((int) config('ftdsk.billing.trial_end_min_hours'))
            ->addMinutes((int) config('ftdsk.billing.checkout_session_minutes'));

        return $until->isBefore($shortestTrialEnd)
            ? PurchaseStart::chargeNowFrom($until)
            : PurchaseStart::trialUntil($until);
    }
}
