<?php

namespace App\Enums;

enum BillingInterval: string
{
    case Month = 'month';
    case Year = 'year';

    /** Sąrašo kaina centais (D-269: pakviestiems ta pati 19,90 € ir 199 €). */
    public function listPriceCents(): int
    {
        return (int) config('ftdsk.landing.price_'.($this === self::Month ? 'monthly' : 'yearly').'_cents');
    }
}
