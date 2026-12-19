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
        if ($this->secret === '') {
            throw new PaymentGatewayFailed('The Stripe secret key is not configured.');
        }

        try {
            $customer = (new StripeClient($this->secret))->charges->retrieve($chargeId)->customer;
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayFailed('Stripe did not return the charge (code: '.($e->getStripeCode() ?? 'none').', HTTP '.(string) $e->getHttpStatus().').');
        } catch (ExceptionInterface) {
            throw new PaymentGatewayFailed('The Stripe SDK refused the charge request.');
        }

        return is_string($customer) && $customer !== '' ? $customer : null;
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
