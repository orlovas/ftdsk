<?php

namespace App\Support;

/**
 * Ką kabinetas rodo iš Stripe: kortelės prekės ženklas ir 4 paskutiniai skaitmenys (pačios kortelės neturime niekada, D-493) ir
 * suplanuotas intervalo keitimas ir dabartinė kaina centais (pakviestojo kaina gali skirtis nuo sąrašo kainos). Viskas neprivaloma: Stripe neatsakė ar ko nors nėra – kabinetas rodo likusį.
 */
final readonly class SubscriptionDetails
{
    public function __construct(
        public ?string $cardBrand = null,
        public ?string $cardLast4 = null,
        public ?string $pendingPriceId = null,
        public ?int $pendingAt = null,
        public ?int $amountCents = null,
        public ?int $pendingAmountCents = null,
    ) {}
}
