<?php

namespace App\Support;

/**
 * Vienas Stripe grąžinimas, kaip jo reikia kreditiniam dokumentui: suma centais, valiuta didžiosiomis raidėmis.
 * $withdrawnSubscriptionId – prenumerata, kurios vartotojas atsisakė per 14 dienų (Withdrawal); kitiems grąžinimams null.
 */
final readonly class StripeRefund
{
    public function __construct(
        public string $id,
        public int $amountCents,
        public string $currency = 'EUR',
        public ?string $withdrawnSubscriptionId = null,
    ) {}
}
