<?php

namespace App\Support;

/**
 * Stripe prenumeratos momentinė būsena dublių sprendimui (D-491): sukūrimo laikas ir tikroji būsena Stripe pusėje,
 * kad vietinio veidrodžio vėlavimas ar mirusi prenumerata nenugalėtų gyvos.
 */
final readonly class SubscriptionSnapshot
{
    public function __construct(
        public int $created,
        public ?string $status = null,
    ) {}
}
