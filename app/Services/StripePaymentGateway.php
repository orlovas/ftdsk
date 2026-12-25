<?php

namespace App\Services;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Services\Billing\StripeInvoice;
use App\Services\Billing\SubscriptionHandler;
use App\Services\Billing\WebhookEvent;
use App\Support\BalanceEntry;
use App\Support\CardUpdateRequest;
use App\Support\ChargeRefunds;
use App\Support\CheckoutRedirect;
use App\Support\CheckoutSessionRequest;
use App\Support\FirstPayment;
use App\Support\StripeRefund;
use App\Support\SubscriptionDetails;
use App\Support\SubscriptionSnapshot;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\ExceptionInterface;
use Stripe\StripeClient;
use Throwable;

/**
 * Checkout Session per stripe/stripe-php (D-482). Parametrus sudaro CheckoutSessionRequest::toStripeParameters(), čia tik
 * iškvietimas. Raktas – tik iš aplinkos (STRIPE_SECRET, test režimas), į žinutes ir žurnalus nepatenka: klaidoje lieka tik
 * Stripe kodas. Grąžinamas adresas privalo būti Stripe Checkout (D-484: tik jį leidžia CSP form-action).
 */
final class StripePaymentGateway implements PaymentGateway
{
    /** Grąžinimo metaduomenų raktas: kurios prenumeratos vartotojas atsisakė. */
    private const string WITHDRAWN = 'withdrawn_subscription';

    /** Grąžinimo būsenos, kai pinigai klientui nenuėjo. */
    private const array LOST = ['failed', 'canceled'];

    public function __construct(private readonly string $secret) {}

    public function isLive(): bool
    {
        // rk_ – ribotas Stripe raktas: pinigai juo tokie pat tikri.
        return Str::startsWith($this->secret, ['sk_live_', 'rk_live_']);
    }

    public function ensureCustomer(string $accountId, ?string $email): string
    {
        $customer = $this->stripe('create the customer', function (StripeClient $client) use ($accountId, $email): mixed {
            $params = ['metadata' => ['account_id' => $accountId]];

            if ($email !== null && $email !== '') {
                $params['email'] = $email;
            }

            return $client->customers->create($params, ['idempotency_key' => 'ftdsk-customer-'.$accountId])->id;
        });

        if (! is_string($customer) || $customer === '') {
            throw new PaymentGatewayFailed('Stripe did not return a customer id.');
        }

        return $customer;
    }

    public function expireOpenCheckoutSessions(string $customerId): void
    {
        $this->stripe('expire open Checkout Sessions', function (StripeClient $client) use ($customerId): void {
            foreach ($client->checkout->sessions->all(['customer' => $customerId, 'status' => 'open', 'limit' => 100])->autoPagingIterator() as $open) {
                $client->checkout->sessions->expire((string) $open->id);
            }
        });
    }

    public function disputeStatus(string $disputeId): ?string
    {
        $status = $this->stripe('return the dispute', fn (StripeClient $client): mixed => $client->disputes->retrieve($disputeId)->status);

        return is_string($status) && $status !== '' ? $status : null;
    }

    public function createCheckoutSession(CheckoutSessionRequest $request): CheckoutRedirect
    {
        if ($this->secret === '') {
            throw new PaymentGatewayFailed('The Stripe secret key is not configured.');
        }

        try {
            $session = (new StripeClient($this->secret))->checkout->sessions->create($request->toStripeParameters());
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayFailed('Stripe did not create the Checkout Session (code: '.($e->getStripeCode() ?? 'none').', HTTP '.(string) $e->getHttpStatus().').');
        } catch (ExceptionInterface) {
            throw new PaymentGatewayFailed('The Stripe SDK refused the Checkout Session request.');
        }

        return self::redirectFrom((string) $session->id, $session->url);
    }

    public function customerOfCharge(string $chargeId): ?string
    {
        $customer = $this->stripe('return the charge', fn (StripeClient $client): mixed => $client->charges->retrieve($chargeId)->customer);

        return is_string($customer) && $customer !== '' ? $customer : null;
    }

    public function balanceEntries(CarbonInterface $from, CarbonInterface $to): array
    {
        /** @var list<BalanceEntry> $entries */
        $entries = $this->stripe('return the balance transactions', function (StripeClient $client) use ($from, $to): array {
            $entries = [];

            $period = ['gte' => $from->getTimestamp(), 'lte' => $to->getTimestamp() - 1];

            foreach ($client->balanceTransactions->all(['created' => $period, 'limit' => 100, 'expand' => ['data.source']])->autoPagingIterator() as $row) {
                $source = Arr::wrap($row->toArray()['source'] ?? null);
                $id = $source['id'] ?? $source[0] ?? null;
                // Grąžinimą atpažįsta jo paties id: pagal mokėjimą jis rodytų į sąskaitą, ne į kreditinį dokumentą.
                $intent = in_array($source['object'] ?? null, ['charge', 'dispute'], true) ? $source['payment_intent'] ?? null : null;
                $entries[] = new BalanceEntry($row->type, $row->created, $row->amount, $row->fee, $row->net, strtoupper($row->currency),
                    is_string($id) ? $id : null, self::invoiceOfIntent($client, $intent));
            }

            return $entries;
        });

        return array_reverse($entries);
    }

    public function refundsOfCharge(string $chargeId): ChargeRefunds
    {
        /** @var array{invoice: mixed, refunds: list<array<string, mixed>>} $found */
        $found = $this->stripe('return the refunds of the charge', function (StripeClient $client) use ($chargeId): array {
            $intent = $client->charges->retrieve($chargeId)->payment_intent;
            $invoice = self::invoiceOfIntent($client, $intent);

            $refunds = [];

            foreach ($client->refunds->all(['charge' => $chargeId, 'limit' => 100])->autoPagingIterator() as $refund) {
                $refunds[] = $refund->toArray();
            }

            return ['invoice' => $invoice, 'refunds' => $refunds];
        });

        return self::chargeRefunds($found['invoice'], $found['refunds']);
    }

    /** Stripe sąskaita, kurią apmokėjo šis PaymentIntent: naujesnė API jos prie mokėjimo neberašo. */
    private static function invoiceOfIntent(StripeClient $client, mixed $intent): ?string
    {
        if (! is_string($intent) || $intent === '') {
            return null;
        }

        $payments = $client->invoicePayments->all(['payment' => ['type' => 'payment_intent', 'payment_intent' => $intent], 'limit' => 1])->toArray();
        $invoice = Arr::get($payments, 'data.0.invoice');

        return is_string($invoice) ? $invoice : null;
    }

    /**
     * Stripe sąrašas (naujausi pirmi) mūsų pavidalu. Atskira funkcija, kad ją galima patikrinti be Stripe.
     *
     * @param  list<array<string, mixed>>  $refunds
     */
    public static function chargeRefunds(mixed $invoice, array $refunds): ChargeRefunds
    {
        $valid = [];

        foreach (array_reverse($refunds) as $refund) {
            $id = Arr::get($refund, 'id');
            $amount = Arr::get($refund, 'amount');
            $currency = Arr::get($refund, 'currency');

            if (in_array(Arr::get($refund, 'status'), self::LOST, true)) {
                continue;
            }

            if (! is_string($id) || ! is_int($amount) || ! is_string($currency)) {
                // Neperskaitytas grąžinimas reikštų pinigus be dokumento: geriau klaida ir pakartotas įvykis.
                throw new PaymentGatewayFailed('Stripe returned a refund without an id, amount or currency.');
            }

            $withdrawn = Arr::get($refund, 'metadata.'.self::WITHDRAWN);
            $valid[] = new StripeRefund($id, $amount, strtoupper($currency), is_string($withdrawn) && $withdrawn !== '' ? $withdrawn : null);
        }

        return new ChargeRefunds(is_string($invoice) && $invoice !== '' ? $invoice : null, $valid);
    }

    public function firstPayment(string $subscriptionId): ?FirstPayment
    {
        /** @var list<array<string, mixed>> $invoices */
        $invoices = $this->stripe('return the invoices of the subscription', function (StripeClient $client) use ($subscriptionId): array {
            $paid = [];

            foreach ($client->invoices->all(['subscription' => $subscriptionId, 'status' => 'paid', 'limit' => 100])->autoPagingIterator() as $invoice) {
                $paid[] = $invoice->toArray();
            }

            return $paid;
        });

        return self::earliestPayment($invoices);
    }

    /**
     * Atskira funkcija, kad ją galima patikrinti be Stripe.
     *
     * @param  list<array<string, mixed>>  $invoices
     */
    public static function earliestPayment(array $invoices): ?FirstPayment
    {
        $first = null;

        foreach ($invoices as $data) {
            $invoice = StripeInvoice::fromEvent(new WebhookEvent('-', 'invoice', 0, false, $data));

            if ($invoice === null || $invoice->amountPaid <= 0) {
                continue;
            }

            $paidAt = Arr::get($data, 'status_transitions.paid_at');

            if (! is_int($paidAt) || $invoice->periodStart === null || $invoice->periodEnd === null) {
                throw new PaymentGatewayFailed('Stripe returned a paid invoice without its payment time or period.');
            }

            if ($first === null || $paidAt < $first->paidAt) {
                $first = new FirstPayment($invoice->id, $invoice->amountPaid, $paidAt, $invoice->periodStart, $invoice->periodEnd);
            }
        }

        return $first;
    }

    public function refundWithdrawal(string $stripeInvoiceId, int $amountCents, string $subscriptionId): void
    {
        $this->stripe('refund the withdrawal', function (StripeClient $client) use ($stripeInvoiceId, $amountCents, $subscriptionId): void {
            $payment = $client->invoicePayments->all(['invoice' => $stripeInvoiceId, 'status' => 'paid', 'limit' => 1])->toArray();
            $reference = array_filter([
                'payment_intent' => Arr::get($payment, 'data.0.payment.payment_intent'),
                'charge' => Arr::get($payment, 'data.0.payment.charge'),
            ], is_string(...));

            if ($reference === []) {
                throw new PaymentGatewayFailed('Stripe has no payment to refund for the invoice.');
            }

            $reference = array_slice($reference, 0, 1);

            $lost = 0;

            foreach ($client->refunds->all($reference + ['limit' => 100])->autoPagingIterator() as $refund) {
                if (($refund->metadata[self::WITHDRAWN] ?? null) !== $subscriptionId) {
                    continue;
                }

                if (! in_array($refund->status, self::LOST, true)) {
                    return;
                }

                $lost++;
            }

            // Nepavykęs grąžinimas skaičiuojamas rakte: su tuo pačiu raktu Stripe grąžintų tą patį nepavykusį atsakymą.
            $created = $client->refunds->create($reference + [
                'amount' => $amountCents,
                'reason' => 'requested_by_customer',
                'metadata' => [self::WITHDRAWN => $subscriptionId],
            ], ['idempotency_key' => 'ftdsk-withdrawal-'.$stripeInvoiceId.'-'.$amountCents.'-'.$lost]);

            if (in_array($created->status, self::LOST, true)) {
                throw new PaymentGatewayFailed('Stripe could not refund the withdrawal.');
            }
        });
    }

    public function subscriptionSnapshot(string $subscriptionId): SubscriptionSnapshot
    {
        /** @var array<string, mixed> $data */
        $data = $this->stripe('return the subscription', fn (StripeClient $client): mixed => $client->subscriptions->retrieve($subscriptionId)->toArray());
        $created = Arr::get($data, 'created');
        $status = Arr::get($data, 'status');

        return new SubscriptionSnapshot(
            is_int($created) ? $created : 0,
            is_string($status) && $status !== '' ? $status : null,
        );
    }

    public function cancelDuplicateSubscription(string $subscriptionId): bool
    {
        return (bool) $this->stripe('cancel the duplicate subscription', function (StripeClient $client) use ($subscriptionId): bool {
            $status = $client->subscriptions->retrieve($subscriptionId)->status;

            if (! in_array($status, SubscriptionHandler::DEAD, true)) {
                $client->subscriptions->cancel($subscriptionId, ['prorate' => false, 'invoice_now' => false]);
            }

            $refunded = false;

            foreach ($client->invoices->all(['subscription' => $subscriptionId, 'status' => 'paid', 'limit' => 100])->autoPagingIterator() as $invoice) {
                foreach ($client->invoicePayments->all(['invoice' => $invoice->id, 'status' => 'paid', 'limit' => 100])->autoPagingIterator() as $payment) {
                    $intent = $payment->payment->payment_intent ?? null;
                    $charge = $payment->payment->charge ?? null;
                    // `InvoicePayment::$id` pagal SDK tipą visada eilutė; tikriname tik tuštumą (PHPStan).
                    $key = $payment->id !== '' ? 'ftdsk-duplicate-'.$payment->id : null;

                    if (is_string($intent) && $intent !== '') {
                        $client->refunds->create(['payment_intent' => $intent], ['idempotency_key' => $key ?? 'ftdsk-duplicate-'.$intent]);
                        $refunded = true;
                    } elseif (is_string($charge) && $charge !== '') {
                        $client->refunds->create(['charge' => $charge], ['idempotency_key' => $key ?? 'ftdsk-duplicate-'.$charge]);
                        $refunded = true;
                    }
                }
            }

            return $refunded;
        });
    }

    public function subscriptionDetails(string $subscriptionId): SubscriptionDetails
    {
        /** @var array<string, mixed> $data */
        $data = $this->stripe('return the subscription', fn (StripeClient $client): mixed => $client->subscriptions->retrieve($subscriptionId, ['expand' => ['default_payment_method', 'schedule']])->toArray());
        $brand = Arr::get($data, 'default_payment_method.card.brand');
        $last4 = Arr::get($data, 'default_payment_method.card.last4');
        $amount = Arr::get($data, 'items.data.0.price.unit_amount');
        $amount = is_int($amount) ? $amount : null;

        foreach ((array) Arr::get($data, 'schedule.phases', []) as $phase) {
            $start = Arr::get($phase, 'start_date');
            $price = Arr::get($phase, 'items.0.price');

            if (is_int($start) && $start > time() && is_string($price)) {
                $pendingAmount = $this->priceUnitAmount($price);

                return new SubscriptionDetails(is_string($brand) ? $brand : null, is_string($last4) ? $last4 : null, $price, $start, $amount, $pendingAmount);
            }
        }

        return new SubscriptionDetails(is_string($brand) ? $brand : null, is_string($last4) ? $last4 : null, null, null, $amount);
    }

    public function cancelSubscription(string $subscriptionId, bool $immediately): void
    {
        $this->stripe('cancel the subscription', fn (StripeClient $client): mixed => $immediately
            ? $client->subscriptions->cancel($subscriptionId, ['prorate' => false, 'invoice_now' => false])
            : $client->subscriptions->update($subscriptionId, ['cancel_at_period_end' => true]));
    }

    public function resumeSubscription(string $subscriptionId): void
    {
        $this->stripe('resume the subscription', fn (StripeClient $client): mixed => $client->subscriptions->update($subscriptionId, ['cancel_at_period_end' => false]));
    }

    public function createCardUpdateSession(CardUpdateRequest $request): CheckoutRedirect
    {
        $session = $this->stripe('create the card update session', fn (StripeClient $client): mixed => $client->checkout->sessions->create($request->toStripeParameters())->toArray());
        $data = is_array($session) ? $session : [];

        return self::redirectFrom((string) Arr::get($data, 'id'), Arr::get($data, 'url'));
    }

    public function useNewCard(string $setupIntentId, string $customerId, string $subscriptionId): bool
    {
        return (bool) $this->stripe('set the new card', function (StripeClient $client) use ($setupIntentId, $customerId, $subscriptionId): bool {
            $intent = $client->setupIntents->retrieve($setupIntentId);

            if ($intent->status !== 'succeeded' || $intent->customer !== $customerId) {
                return false;
            }

            $metaSubscription = $intent->metadata->subscription_id ?? null;

            if (! is_string($metaSubscription) || $metaSubscription !== $subscriptionId) {
                return false;
            }

            $method = $intent->payment_method;

            if (! is_string($method) || $method === '') {
                return false;
            }

            try {
                $client->subscriptions->update($subscriptionId, ['default_payment_method' => $method]);
            } catch (ApiErrorException $e) {
                if ($e->getStripeCode() === 'resource_missing' || $e->getHttpStatus() === 404) {
                    return false;
                }

                throw $e;
            }

            $client->customers->update($customerId, ['invoice_settings' => ['default_payment_method' => $method]]);

            return true;
        });
    }

    public function scheduleIntervalChange(string $subscriptionId, string $priceId, BillingInterval $interval): void
    {
        $this->stripe('schedule the interval change', function (StripeClient $client) use ($subscriptionId, $priceId, $interval): mixed {
            $existing = $client->subscriptions->retrieve($subscriptionId)->schedule;
            $created = false;

            if (is_string($existing) && $existing !== '') {
                $schedule = $client->subscriptionSchedules->retrieve($existing);
            } else {
                $schedule = $client->subscriptionSchedules->create(['from_subscription' => $subscriptionId]);
                $created = true;
            }

            $current = self::activeSchedulePhase($schedule->toArray());

            if ($current === null) {
                $client->subscriptionSchedules->release((string) $schedule->id);
                $schedule = $client->subscriptionSchedules->create(['from_subscription' => $subscriptionId]);
                $created = true;
                $current = self::activeSchedulePhase($schedule->toArray());
            }

            if ($current === null) {
                $client->subscriptionSchedules->release((string) $schedule->id);

                throw new PaymentGatewayFailed('Stripe did not return an active schedule phase for the subscription.');
            }

            try {
                return $client->subscriptionSchedules->update((string) $schedule->id, [
                    'end_behavior' => 'release',
                    'phases' => [
                        [
                            'items' => [['price' => Arr::get($current, 'items.0.price'), 'quantity' => 1]],
                            'start_date' => Arr::get($current, 'start_date'),
                            'end_date' => Arr::get($current, 'end_date'),
                        ],
                        [
                            'items' => [['price' => $priceId, 'quantity' => 1]],
                            'duration' => ['interval' => $interval->value, 'interval_count' => 1],
                            'proration_behavior' => 'none',
                        ],
                    ],
                ]);
            } catch (Throwable $e) {
                if ($created) {
                    try {
                        $client->subscriptionSchedules->release((string) $schedule->id);
                    } catch (Throwable $releaseError) {
                        $updateCode = $e instanceof ApiErrorException ? ($e->getStripeCode() ?? 'none').'/HTTP '.(string) $e->getHttpStatus() : $e::class;
                        $releaseCode = $releaseError instanceof ApiErrorException ? ($releaseError->getStripeCode() ?? 'none').'/HTTP '.(string) $releaseError->getHttpStatus() : $releaseError::class;
                        throw new PaymentGatewayFailed('Stripe did not update ('.$updateCode.') or release the interval schedule ('.$releaseCode.').');
                    }
                }

                throw $e;
            }
        });
    }

    /**
     * Aktyvi Schedule fazė (pagal current_phase arba laiką), ne visada phases.0: senas 2 fazių Schedule gali turėti jau
     * pasibaigusią phases.0, kol vyksta phases.1.
     *
     * @param  array<string, mixed>  $schedule
     * @return array<string, mixed>|null
     */
    private static function activeSchedulePhase(array $schedule): ?array
    {
        $phases = (array) Arr::get($schedule, 'phases', []);
        $currentStart = Arr::get($schedule, 'current_phase.start_date');
        $currentEnd = Arr::get($schedule, 'current_phase.end_date');

        if (is_int($currentStart) && is_int($currentEnd)) {
            foreach ($phases as $phase) {
                if (! is_array($phase)) {
                    continue;
                }

                if (Arr::get($phase, 'start_date') === $currentStart && Arr::get($phase, 'end_date') === $currentEnd) {
                    /** @var array<string, mixed> $phase */
                    return $phase;
                }
            }
        }

        $now = time();

        foreach ($phases as $phase) {
            if (! is_array($phase)) {
                continue;
            }

            $start = Arr::get($phase, 'start_date');
            $end = Arr::get($phase, 'end_date');

            if (is_int($start) && is_int($end) && $start <= $now && $end > $now) {
                /** @var array<string, mixed> $phase */
                return $phase;
            }
        }

        return null;
    }

    private function priceUnitAmount(string $priceId): ?int
    {
        try {
            $amount = $this->stripe('return the price', fn (StripeClient $client): mixed => $client->prices->retrieve($priceId)->unit_amount);
        } catch (PaymentGatewayFailed) {
            return null;
        }

        return is_int($amount) ? $amount : null;
    }

    public function revertIntervalChange(string $subscriptionId): void
    {
        $this->stripe('release the interval change', function (StripeClient $client) use ($subscriptionId): mixed {
            $schedule = $client->subscriptions->retrieve($subscriptionId)->schedule;

            return is_string($schedule) && $schedule !== '' ? $client->subscriptionSchedules->release($schedule) : null;
        });
    }

    /**
     * Visi Stripe kvietimai eina čia: raktas tik iš aplinkos, klaidoje lieka tik Stripe kodas (be užklausos ir atsakymo turinio).
     *
     * @param  callable(StripeClient): mixed  $call
     */
    private function stripe(string $what, callable $call): mixed
    {
        if ($this->secret === '') {
            throw new PaymentGatewayFailed('The Stripe secret key is not configured.');
        }

        try {
            return $call(new StripeClient($this->secret));
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayFailed('Stripe did not '.$what.' (code: '.($e->getStripeCode() ?? 'none').', HTTP '.(string) $e->getHttpStatus().').');
        } catch (ExceptionInterface) {
            throw new PaymentGatewayFailed('The Stripe SDK refused the request to '.$what.'.');
        }
    }

    /**
     * Vienintelė apsauga nuo atviro nukreipimo (redirect()->away imama iš šliuzo): adresas privalo būti Stripe Checkout, https.
     * Atskira funkcija, kad ją galima patikrinti be Stripe.
     */
    public static function redirectFrom(string $sessionId, mixed $url): CheckoutRedirect
    {
        if (! is_string($url) || ! str_starts_with($url, rtrim((string) config('ftdsk.billing.checkout_host'), '/').'/')) {
            throw new PaymentGatewayFailed('Stripe returned a Checkout Session without a Checkout address.');
        }

        return new CheckoutRedirect($sessionId, $url);
    }
}
