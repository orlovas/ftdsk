<?php

namespace App\Support;

/**
 * Už vieną mokėjimą grąžinti pinigai: kuriai Stripe sąskaitai priklausė mokėjimas (null – jokiai) ir visi galiojantys
 * grąžinimai, seniausias pirmas. Nepavykę ir atšaukti čia nepatenka: pinigai liko pas mus.
 */
final readonly class ChargeRefunds
{
    /**
     * @param  list<StripeRefund>  $refunds
     */
    public function __construct(
        public ?string $stripeInvoiceId = null,
        public array $refunds = [],
    ) {}
}
