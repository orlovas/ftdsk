<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Ką paskyra gali dabar su „Rinktis ftdsk+“ (B10). Sprendžia PurchaseWindow.
 *
 * - available: mygtukas rodomas ir pirkimą galima pradėti.
 * - opensAt: kada mygtukas atsiras; null – jau prieinamas arba pirkti nėra ko (ftdsk+ be pabaigos).
 * - trialEnd: kortelė įvedama dabar, pirmi pinigai nuskaičiuojami šią dieną (Stripe trial_end = plan_until).
 * - billingAnchor: plan_until per arti Stripe trial_end minimumo – nieko nenuskaičiuojama dabar, Stripe billing_cycle_anchor =
 *   plan_until, proration_behavior=none (D-483): pirmas mokestis ir sąskaita atsiranda plan_until momentu.
 * trialEnd, billingAnchor ir opensAt null, o available – mokama iš karto, laikotarpis nuo dabar.
 */
final readonly class PurchaseStart
{
    private function __construct(
        public bool $available,
        public ?Carbon $opensAt = null,
        public ?Carbon $trialEnd = null,
        public ?Carbon $billingAnchor = null,
    ) {}

    public static function immediately(): self
    {
        return new self(true);
    }

    public static function trialUntil(Carbon $planUntil): self
    {
        return new self(true, trialEnd: $planUntil->copy());
    }

    public static function anchoredAt(Carbon $planUntil): self
    {
        return new self(true, billingAnchor: $planUntil->copy());
    }

    public static function opensAt(Carbon $at): self
    {
        return new self(false, opensAt: $at);
    }

    public static function never(): self
    {
        return new self(false);
    }
}
