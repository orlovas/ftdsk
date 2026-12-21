<?php

namespace App\Support;

use App\Enums\BillingInterval;
use Illuminate\Support\Carbon;

/**
 * Viskas, ko reikia Stripe Checkout Session sukurti (B10, D-483). Tik duomenys: Stripe SDK šios klasės nežino, adapteris
 * perduoda toStripeParameters() tiesiai į sesijų kūrimo iškvietimą. Kortelės duomenų čia nėra: jų neturime niekada.
 */
final readonly class CheckoutSessionRequest
{
    public function __construct(
        public string $accountId,
        public BillingInterval $interval,
        public string $priceId,
        public string $successUrl,
        public string $cancelUrl,
        public Carbon $expiresAt,
        public string $locale,
        public ?string $customerId = null,
        public ?string $email = null,
        public ?Carbon $trialEnd = null,
        public ?Carbon $billingAnchor = null,
    ) {}

    /**
     * Grąžina kopiją su priskirtu Stripe kliento id (D-496).
     */
    public function withCustomer(string $customerId): self
    {
        return new self(
            $this->accountId,
            $this->interval,
            $this->priceId,
            $this->successUrl,
            $this->cancelUrl,
            $this->expiresAt,
            $this->locale,
            $customerId,
            $this->email,
            $this->trialEnd,
            $this->billingAnchor,
        );
    }

    /**
     * Tik kortelė (D-493): ir mokėjimui, ir kortelės keitimui. Stripe Dashboard nustatymas lieka antru sluoksniu.
     *
     * @return list<string>
     */
    public static function cardOnly(): array
    {
        return ['card'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toStripeParameters(): array
    {
        $subscription = ['metadata' => ['account_id' => $this->accountId]];

        if ($this->trialEnd !== null) {
            $subscription['trial_end'] = $this->trialEnd->getTimestamp();
        }

        if ($this->billingAnchor !== null) {
            $subscription['billing_cycle_anchor'] = $this->billingAnchor->getTimestamp();
            $subscription['proration_behavior'] = 'none';
        }

        $parameters = [
            'mode' => 'subscription',
            'line_items' => [['price' => $this->priceId, 'quantity' => 1]],
            'allowed_payment_method_types' => self::cardOnly(),
            'payment_method_collection' => 'always',
            'client_reference_id' => $this->accountId,
            'success_url' => $this->successUrl,
            'cancel_url' => $this->cancelUrl,
            'expires_at' => $this->expiresAt->getTimestamp(),
            'locale' => $this->locale,
            'subscription_data' => $subscription,
        ];

        if ($this->customerId !== null) {
            $parameters['customer'] = $this->customerId;
        } elseif ($this->email !== null) {
            $parameters['customer_email'] = $this->email;
        }

        return $parameters;
    }
}
