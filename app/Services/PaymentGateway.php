<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayFailed;
use App\Support\CheckoutRedirect;
use App\Support\CheckoutSessionRequest;

/**
 * Vienintelė siena tarp programos ir mokėjimų tiekėjo (D-482): testuose – Tests\Support\FakePaymentGateway, gamyboje –
 * StripePaymentGateway. Stripe SDK kitur nenaudojamas (tests/Architecture/StripeSdkTest).
 */
interface PaymentGateway
{
    /**
     * @throws PaymentGatewayFailed
     */
    public function createCheckoutSession(CheckoutSessionRequest $request): CheckoutRedirect;

    /**
     * Stripe kliento id, kuriam priklauso mokėjimas (ginčo įvykis neturi kliento). Null – mokėjimas be kliento.
     *
     * @throws PaymentGatewayFailed
     */
    public function customerOfCharge(string $chargeId): ?string;
}
