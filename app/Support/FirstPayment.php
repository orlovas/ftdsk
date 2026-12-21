<?php

namespace App\Support;

/** Pirmasis tikras prenumeratos mokėjimas (ne 0 €): nuo jo skaičiuojamos atsisakymo dienos (D-463). Laikai – unix sekundės. */
final readonly class FirstPayment
{
    public function __construct(
        public string $stripeInvoiceId,
        public int $amountCents,
        public int $paidAt,
        public int $periodStart,
        public int $periodEnd,
    ) {}
}
