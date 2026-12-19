<?php

namespace App\Support;

/**
 * Sukurta Checkout Session: kur nukreipti pirkėjo naršyklę. Sesijos id kol kas niekur nesaugomas (apmokėjimą patvirtina tik
 * vebhukas, o paskyrą jis randa pagal client_reference_id).
 */
final readonly class CheckoutRedirect
{
    public function __construct(
        public string $sessionId,
        public string $url,
    ) {}
}
