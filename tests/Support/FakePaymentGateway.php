<?php

namespace Tests\Support;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Services\PaymentGateway;
use App\Support\CardUpdateRequest;
use App\Support\CheckoutRedirect;
use App\Support\CheckoutSessionRequest;
use App\Support\SubscriptionDetails;
use App\Support\SubscriptionSnapshot;

/**
 * Mokėjimų šliuzas testams: tikras Stripe nekviečiamas (tinklas uždarytas). Užklausos renkamos atmintyje, atsakymas –
 * Checkout adreso pavidalo nuoroda.
 */
final class FakePaymentGateway implements PaymentGateway
{
    public const string URL = 'https://checkout.stripe.com/c/pay/cs_test_fake';

    /** @var list<CheckoutSessionRequest> */
    public array $requests = [];

    public bool $fails = false;

    /** @var array<string, int> prenumeratos id → kada Stripe ją sukūrė (unix) */
    public array $subscriptionCreated = [];

    /** @var array<string, string> prenumeratos id → tikroji būsena Stripe pusėje */
    public array $subscriptionStatuses = [];

    /** @var list<string> prenumeratos, už kurias jau buvo nurašyta (jas atšaukiant pinigai grąžinami) */
    public array $chargedSubscriptions = [];

    /** @var list<string> prenumeratos, kurias šliuzas atšaukė kaip dublį */
    public array $cancelledDuplicates = [];

    /** @var list<string> iš jų tos, kurioms buvo grąžinti pinigai */
    public array $refundedDuplicates = [];

    /** @var array<string, string> Stripe mokėjimo id → kliento id, kurį šliuzas „randa“ */
    public array $chargeCustomers = [];

    public function createCheckoutSession(CheckoutSessionRequest $request): CheckoutRedirect
    {
        $this->requests[] = $request;

        if ($this->fails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail.');
        }

        return new CheckoutRedirect('cs_test_fake', self::URL);
    }

    public function customerOfCharge(string $chargeId): ?string
    {
        if ($this->fails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail.');
        }

        return $this->chargeCustomers[$chargeId] ?? null;
    }

    public function subscriptionSnapshot(string $subscriptionId): SubscriptionSnapshot
    {
        if ($this->fails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail.');
        }

        return new SubscriptionSnapshot(
            $this->subscriptionCreated[$subscriptionId] ?? 0,
            $this->subscriptionStatuses[$subscriptionId] ?? null,
        );
    }

    public function cancelDuplicateSubscription(string $subscriptionId): bool
    {
        if ($this->fails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail.');
        }

        $this->cancelledDuplicates[] = $subscriptionId;
        $refunded = in_array($subscriptionId, $this->chargedSubscriptions, true);

        if ($refunded) {
            $this->refundedDuplicates[] = $subscriptionId;
        }

        return $refunded;
    }

    /** @var list<array{string, bool}> prenumeratos id ir ar atšaukta iškart (false – laikotarpio pabaigoje) */
    public array $cancellations = [];

    /** @var list<string> */
    public array $resumed = [];

    /** @var list<CardUpdateRequest> */
    public array $cardSessions = [];

    /** @var list<array{string, string, string}> SetupIntent, klientas, prenumerata */
    public array $newCards = [];

    /** @var list<array{string, string, string}> prenumerata, Price, intervalas */
    public array $scheduled = [];

    /** @var list<string> */
    public array $reverted = [];

    /** @var array<string, SubscriptionDetails> */
    public array $details = [];

    public function subscriptionDetails(string $subscriptionId): SubscriptionDetails
    {
        $this->failIfTold();

        return $this->details[$subscriptionId] ?? new SubscriptionDetails;
    }

    public function cancelSubscription(string $subscriptionId, bool $immediately): void
    {
        $this->failIfTold();
        $this->cancellations[] = [$subscriptionId, $immediately];
    }

    public function resumeSubscription(string $subscriptionId): void
    {
        $this->failIfTold();
        $this->resumed[] = $subscriptionId;
    }

    public function createCardUpdateSession(CardUpdateRequest $request): CheckoutRedirect
    {
        $this->failIfTold();
        $this->cardSessions[] = $request;

        return new CheckoutRedirect('cs_test_card', self::URL);
    }

    public bool $cardUpdateReturns = true;

    public function useNewCard(string $setupIntentId, string $customerId, string $subscriptionId): bool
    {
        $this->failIfTold();

        if (! $this->cardUpdateReturns) {
            return false;
        }

        $this->newCards[] = [$setupIntentId, $customerId, $subscriptionId];

        return true;
    }

    public function scheduleIntervalChange(string $subscriptionId, string $priceId, BillingInterval $interval): void
    {
        $this->failIfTold();
        $this->scheduled[] = [$subscriptionId, $priceId, $interval->value];
    }

    public function revertIntervalChange(string $subscriptionId): void
    {
        $this->failIfTold();
        $this->reverted[] = $subscriptionId;
    }

    private function failIfTold(): void
    {
        if ($this->fails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail.');
        }
    }
}
