<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Mokėjimų šliuzas negalėjo sukurti Checkout Session (Stripe atsisakė, neprieinamas arba neatsakė tinkamo adreso).
 * Žinutėje – tik Stripe klaidos kodas: rakto, užklausos ir atsakymo turinio čia nėra (docs/billing.md, „Kas nesaugoma“).
 */
final class PaymentGatewayFailed extends RuntimeException {}
