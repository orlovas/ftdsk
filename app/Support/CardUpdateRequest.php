<?php

namespace App\Support;

/**
 * Kortelės keitimas per Checkout `setup` režimą (D-493): kortelės duomenis surenka tik Stripe, mes gauname tik SetupIntent id ir
 * vebhuku nustatome ją prenumeratai. Tik kortelė (`allowed_payment_method_types`, API 2026-09-30.endive+, D-494).
 */
final readonly class CardUpdateRequest
{
    public function __construct(
        public string $accountId,
        public string $customerId,
        public string $subscriptionId,
        public string $successUrl,
        public string $cancelUrl,
        public string $locale,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toStripeParameters(): array
    {
        return [
            'mode' => 'setup',
            'customer' => $this->customerId,
            'allowed_payment_method_types' => CheckoutSessionRequest::cardOnly(),
            'currency' => 'eur',
            'setup_intent_data' => ['metadata' => ['subscription_id' => $this->subscriptionId, 'account_id' => $this->accountId]],
            'success_url' => $this->successUrl,
            'cancel_url' => $this->cancelUrl,
            'locale' => $this->locale,
        ];
    }
}
