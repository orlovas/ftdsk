<?php

namespace Tests\Support;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Services\PaymentGateway;
use App\Support\BalanceEntry;
use App\Support\CardUpdateRequest;
use App\Support\ChargeRefunds;
use App\Support\CheckoutRedirect;
use App\Support\CheckoutSessionRequest;
use App\Support\FirstPayment;
use App\Support\SubscriptionDetails;
use App\Support\SubscriptionSnapshot;
use Carbon\CarbonInterface;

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

    public bool $live = false;

    /** @var list<BalanceEntry> ką grąžina balanceEntries() */
    public array $balance = [];

    /** @var list<array{string, string}> kokių laikotarpių (UTC) balanso prašyta */
    public array $balancePeriods = [];

    /** @var list<array{string, ?string}> paskyros id ir el. paštas, kuriems sukuriamas Stripe klientas */
    public array $ensuredCustomers = [];

    /** @var array<string, string> paskyros id → Stripe kliento id */
    public array $customers = [];

    /** @var list<string> Stripe klientai, kuriems uždarytos atidarytos Checkout sesijos */
    public array $expiredSessionsFor = [];

    /** @var array<string, string> ginčo id → dabartinė būsena Stripe pusėje */
    public array $disputeStatuses = [];

    /** @var list<string> ginčų id, kurių būsena patikrinta */
    public array $disputeLookups = [];

    /** @var list<string> mokėjimų id, kurių klientas užklaustas Stripe */
    public array $chargeLookups = [];

    /** @var list<string> veiksmų tvarka patikrinti (pvz., expire prieš create) */
    public array $order = [];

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

    public function isLive(): bool
    {
        return $this->live;
    }

    public function ensureCustomer(string $accountId, ?string $email): string
    {
        $this->failIfTold();
        $this->ensuredCustomers[] = [$accountId, $email];
        $this->order[] = 'ensureCustomer:'.$accountId;

        return $this->customers[$accountId] ?? 'cus_created_'.$accountId;
    }

    public function expireOpenCheckoutSessions(string $customerId): void
    {
        $this->failIfTold();
        $this->expiredSessionsFor[] = $customerId;
        $this->order[] = 'expire:'.$customerId;
    }

    public function disputeStatus(string $disputeId): ?string
    {
        $this->failIfTold();
        $this->disputeLookups[] = $disputeId;

        return $this->disputeStatuses[$disputeId] ?? null;
    }

    public function createCheckoutSession(CheckoutSessionRequest $request): CheckoutRedirect
    {
        $this->requests[] = $request;
        $this->order[] = 'createCheckout:'.($request->customerId ?? '');

        if ($this->fails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail.');
        }

        return new CheckoutRedirect('cs_test_fake', self::URL);
    }

    public function customerOfCharge(string $chargeId): ?string
    {
        $this->chargeLookups[] = $chargeId;

        if ($this->fails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail.');
        }

        return $this->chargeCustomers[$chargeId] ?? null;
    }

    /** @var array<string, ChargeRefunds> Stripe mokėjimo id → kas už jį grąžinta */
    public array $chargeRefunds = [];

    public function refundsOfCharge(string $chargeId): ChargeRefunds
    {
        $this->failIfTold();

        return $this->chargeRefunds[$chargeId] ?? new ChargeRefunds;
    }

    /** @var array<string, FirstPayment> prenumeratos id → pirmas mokėjimas */
    public array $firstPayments = [];

    /** @var list<array{string, int, string}> Stripe sąskaita, centai, prenumerata */
    public array $withdrawalRefunds = [];

    public function firstPayment(string $subscriptionId): ?FirstPayment
    {
        $this->failIfTold();
        $this->order[] = 'firstPayment:'.$subscriptionId;

        return $this->firstPayments[$subscriptionId] ?? null;
    }

    public function refundWithdrawal(string $stripeInvoiceId, int $amountCents, string $subscriptionId): void
    {
        $this->failIfTold();
        $this->order[] = 'refund:'.$subscriptionId;

        // Kaip tikrasis: už tos pačios prenumeratos atsisakymą antrą kartą negrąžinama.
        if (! in_array($subscriptionId, array_column($this->withdrawalRefunds, 2), true)) {
            $this->withdrawalRefunds[] = [$stripeInvoiceId, $amountCents, $subscriptionId];
        }
    }

    public bool $cancelFails = false;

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

        if ($this->cancelFails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail the cancellation.');
        }

        $this->cancellations[] = [$subscriptionId, $immediately];
        $this->order[] = 'cancel:'.$subscriptionId.':'.($immediately ? 'now' : 'end');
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
        $this->order[] = 'createCard:'.$request->customerId;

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
        $this->order[] = 'revert:'.$subscriptionId;
    }

    private function failIfTold(): void
    {
        if ($this->fails) {
            throw new PaymentGatewayFailed('The fake gateway was told to fail.');
        }
    }

    public function balanceEntries(CarbonInterface $from, CarbonInterface $to): array
    {
        if ($this->fails) {
            throw new PaymentGatewayFailed('Fake failure.');
        }

        $this->balancePeriods[] = [$from->copy()->utc()->format('Y-m-d H:i:s'), $to->copy()->utc()->format('Y-m-d H:i:s')];

        return $this->balance;
    }
}
