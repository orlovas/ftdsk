<?php

namespace App\Support;

use App\Enums\Plan;
use App\Models\Account;
use Illuminate\Support\Carbon;

/**
 * Kada paskyra gali pirkti ftdsk+ ir kada nuskaičiuojami pirmi pinigai (B10, D-464).
 *
 * - Galiojantis tarifas Free (taip pat pasibaigęs ftdsk+, net jei ftdsk:expire-plans dar nepaleista) – pirkti iš karto.
 * - plan_until – laiko momentas (dienos pabaiga UTC, AccountTerms): trial_end lygiai jis, t. y. pinigai nuskaičiuojami tą
 *   akimirką, kai baigtųsi ftdsk+; kurią datą rodyti žmogui, sprendžia ekranas (kaip AccountTerms::date).
 * - ftdsk+ be pabaigos (plan_until null, sutarta ranka) – pirkti nėra ko.
 * - ftdsk+ su pabaiga toliau nei ftdsk.billing.window_days – mygtuko nėra iki window_days prieš pabaigą.
 * - Lange: kortelė dabar, pinigai plan_until dieną (Stripe trial_end). Stripe Checkout reikalauja trial_end bent
 *   trial_end_min_hours į priekį; sesija gyvena checkout_session_minutes, todėl tiek pridedama atsargai.
 * - Arčiau nei tas minimumas – nieko nenuskaičiuojama dabar: billing_cycle_anchor = plan_until, proration_behavior=none
 *   (D-483); pagal Stripe dokumentaciją (patikrinta 2026-12-18)
 *   sąskaita nekuriama iki pirmo mokamo laikotarpio. Jei vis tiek ateitų 0 € invoice.paid, vebhukas plan_until nejudina.
 *
 * Ar paskyra jau turi aktyvią prenumeratą, čia nesprendžiama: tai stulpelis iš billing-schema (laukia „taip“).
 */
final class PurchaseWindow
{
    public static function forAccount(Account $account): PurchaseStart
    {
        $until = $account->plan_until;

        // Pabaiga lygiai „dabar“ – jau ne ftdsk+ (effectivePlan tai mato tik po sekundės).
        if ($account->effectivePlan() === Plan::Free || ($until !== null && ! $until->isFuture())) {
            return PurchaseStart::immediately();
        }

        if ($until === null) {
            return PurchaseStart::never();
        }

        $now = Carbon::now();
        $anchorCutoff = $now->copy()
            ->addMinutes((int) config('ftdsk.billing.checkout_session_minutes') + (int) config('ftdsk.billing.anchor_buffer_minutes'));

        // Jei iki pabaigos liko mažiau nei Checkout sesijos gyvenimas + atsarga, inkaras spėtų tapti praeitimi.
        if ($until->isBefore($anchorCutoff)) {
            return PurchaseStart::immediately();
        }

        $opensAt = $until->copy()->subDays((int) config('ftdsk.billing.window_days'));

        if ($now->isBefore($opensAt)) {
            return PurchaseStart::opensAt($opensAt);
        }

        $shortestTrialEnd = $now->copy()
            ->addHours((int) config('ftdsk.billing.trial_end_min_hours'))
            ->addMinutes((int) config('ftdsk.billing.checkout_session_minutes'));

        return $until->isBefore($shortestTrialEnd)
            ? PurchaseStart::anchoredAt($until)
            : PurchaseStart::trialUntil($until);
    }
}
