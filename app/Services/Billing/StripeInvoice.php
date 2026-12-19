<?php

namespace App\Services\Billing;

/**
 * Sąskaita (Stripe invoice) iš įvykio, kaip jos reikia mūsų pusei. Laukų kelių yra du, nes pagal Stripe API versiją
 * (2025-03-31.basil ir vėliau, ir ankstesnes) prenumerata ir kaina laikomi skirtingose vietose: skaitoma abu, trūkstamas – null.
 * Kortelės ir pirkėjo adresų čia nėra: nereikalingi ir nesaugomi.
 */
final readonly class StripeInvoice
{
    public function __construct(
        public string $id,
        public ?string $customerId,
        public ?string $subscriptionId,
        public ?string $metadataAccountId,
        public int $amountPaid,
        public string $currency,
        public ?string $billingReason,
        public int $attemptCount,
        public ?int $periodStart,
        public ?int $periodEnd,
        public ?string $priceId,
        public ?string $recurringInterval,
        public ?string $chargeId,
        public ?string $email,
        public ?string $customerName,
    ) {}

    public static function fromEvent(WebhookEvent $event): ?self
    {
        $id = $event->string('id');

        if ($id === null) {
            return null;
        }

        return new self(
            $id,
            $event->string('customer'),
            $event->string('parent.subscription_details.subscription') ?? $event->string('subscription'),
            $event->string('parent.subscription_details.metadata.account_id') ?? $event->string('subscription_details.metadata.account_id'),
            $event->int('amount_paid') ?? 0,
            strtoupper($event->string('currency') ?? ''),
            $event->string('billing_reason'),
            $event->int('attempt_count') ?? 0,
            $event->int('lines.data.0.period.start'),
            $event->int('lines.data.0.period.end'),
            $event->string('lines.data.0.pricing.price_details.price') ?? $event->string('lines.data.0.price.id'),
            $event->string('lines.data.0.price.recurring.interval'),
            $event->string('charge'),
            $event->string('customer_email'),
            $event->string('customer_name'),
        );
    }
}
