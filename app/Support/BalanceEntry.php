<?php

namespace App\Support;

/**
 * Viena Stripe balanso eilutė (mokėjimas, grąžinimas, išmokėjimas, mokestis…): sumos centais su Stripe ženklu, laikas – unix
 * sekundės. $sourceId – ko ji: mokėjimo (ch_), grąžinimo (re_), išmokėjimo (po_) id.
 * $stripeInvoiceId – mokėjimo ar ginčo Stripe sąskaita; grąžinimas atpažįstamas pagal savo id.
 */
final readonly class BalanceEntry
{
    public function __construct(
        public string $type,
        public int $createdAt,
        public int $amountCents,
        public int $feeCents,
        public int $netCents,
        public string $currency,
        public ?string $sourceId,
        public ?string $stripeInvoiceId = null,
    ) {}
}
