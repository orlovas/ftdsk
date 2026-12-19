<?php

namespace Tests\Support;

use App\Exceptions\PaymentGatewayFailed;
use App\Services\PaymentGateway;
use App\Support\CheckoutRedirect;
use App\Support\CheckoutSessionRequest;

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
}
