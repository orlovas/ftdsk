<?php

namespace App\Services\Billing;

use Illuminate\Support\Arr;

/**
 * Sąskaita (Stripe invoice) iš įvykio, kaip jos reikia mūsų pusei. Laukų kelių yra du, nes pagal Stripe API versiją
 * (2025-03-31.basil ir vėliau, ir ankstesnes) prenumerata, kaina ir mokėjimas laikomi skirtingose vietose.
 * Paslaugos eilutė parenkama iš lines.data pagal parent.type = subscription_item_details (ne proporcija), nes Stripe
 * atidėtas pozicijas ir proporcijas rikiuoja prieš pagrindinę eilutę. Kortelės ir pirkėjo adresų čia nėra.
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

        $line = self::subscriptionLine($event->array('lines.data'));
        $periodStart = self::intAt($line, 'period.start');
        $periodEnd = self::intAt($line, 'period.end');
        $priceId = self::stringAt($line, 'pricing.price_details.price') ?? self::stringAt($line, 'price.id');
        $recurringInterval = self::stringAt($line, 'price.recurring.interval');

        return new self(
            $id,
            $event->string('customer'),
            $event->string('parent.subscription_details.subscription') ?? $event->string('subscription'),
            $event->string('parent.subscription_details.metadata.account_id') ?? $event->string('subscription_details.metadata.account_id'),
            $event->int('amount_paid') ?? 0,
            strtoupper($event->string('currency') ?? ''),
            $event->string('billing_reason'),
            $event->int('attempt_count') ?? 0,
            $periodStart,
            $periodEnd,
            $priceId,
            $recurringInterval,
            $event->string('charge') ?? self::paymentReference($event->array('payments.data')),
            $event->string('customer_email'),
            $event->string('customer_name'),
        );
    }

    /**
     * @param  array<array-key, mixed>  $lines
     * @return array<string, mixed>
     */
    private static function subscriptionLine(array $lines): array
    {
        $subscriptionLines = [];

        foreach ($lines as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            if (Arr::get($candidate, 'parent.type') === 'subscription_item_details') {
                /** @var array<string, mixed> $candidate */
                $subscriptionLines[] = $candidate;
            }
        }

        if ($subscriptionLines !== []) {
            $regular = array_values(array_filter(
                $subscriptionLines,
                static fn (array $item): bool => Arr::get($item, 'parent.subscription_item_details.proration') !== true,
            ));
            $pool = $regular !== [] ? $regular : $subscriptionLines;

            usort($pool, static fn (array $a, array $b): int => (self::intAt($b, 'period.end') ?? 0) <=> (self::intAt($a, 'period.end') ?? 0));

            return $pool[0];
        }

        $first = $lines[0] ?? null;

        /** @var array<string, mixed> */
        return is_array($first) ? $first : [];
    }

    /**
     * @param  array<array-key, mixed>  $payments
     */
    private static function paymentReference(array $payments): ?string
    {
        foreach ($payments as $entry) {
            if (! is_array($entry) || Arr::get($entry, 'status') !== 'paid') {
                continue;
            }

            $charge = self::stringAt($entry, 'payment.charge');

            if ($charge !== null) {
                return $charge;
            }

            $intent = self::stringAt($entry, 'payment.payment_intent');

            if ($intent !== null) {
                return $intent;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private static function stringAt(array $source, string $path): ?string
    {
        $value = Arr::get($source, $path);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private static function intAt(array $source, string $path): ?int
    {
        $value = Arr::get($source, $path);

        return is_int($value) ? $value : null;
    }
}
