<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayFailed;
use App\Support\CheckoutRedirect;
use App\Support\CheckoutSessionRequest;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\ExceptionInterface;
use Stripe\StripeClient;

/**
 * Checkout Session per stripe/stripe-php (D-482). Parametrus sudaro CheckoutSessionRequest::toStripeParameters(), čia tik
 * iškvietimas. Raktas – tik iš aplinkos (STRIPE_SECRET, test režimas), į žinutes ir žurnalus nepatenka: klaidoje lieka tik
 * Stripe kodas. Grąžinamas adresas privalo būti Stripe Checkout (D-484: tik jį leidžia CSP form-action).
 */
final class StripePaymentGateway implements PaymentGateway
{
    public function __construct(private readonly string $secret) {}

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

    public function subscriptionCreatedAt(string $subscriptionId): int
    {
        $created = $this->stripe('return the subscription', fn (StripeClient $client): mixed => $client->subscriptions->retrieve($subscriptionId)->created);

        return is_int($created) ? $created : 0;
    }

    public function cancelDuplicateSubscription(string $subscriptionId): bool
    {
        return (bool) $this->stripe('cancel the duplicate subscription', function (StripeClient $client) use ($subscriptionId): bool {
            if ($client->subscriptions->retrieve($subscriptionId)->status !== 'canceled') {
                $client->subscriptions->cancel($subscriptionId, ['prorate' => false, 'invoice_now' => false]);
            }

            $refunded = false;

            foreach ($client->invoices->all(['subscription' => $subscriptionId, 'status' => 'paid', 'limit' => 20])->data as $invoice) {
                foreach ($client->invoicePayments->all(['invoice' => $invoice->id, 'status' => 'paid'])->data as $payment) {
                    $intent = $payment->payment->payment_intent ?? null;

                    if (is_string($intent)) {
                        $client->refunds->create(['payment_intent' => $intent], ['idempotency_key' => 'ftdsk-duplicate-'.$invoice->id]);
                        $refunded = true;
                    }
                }
            }

            return $refunded;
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
