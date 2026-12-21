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

    /**
     * Kada Stripe sukūrė prenumeratą (unix sekundės): iš dviejų prenumeratų paliekama ankstesnė (D-491).
     *
     * @throws PaymentGatewayFailed
     */
    public function subscriptionCreatedAt(string $subscriptionId): int;

    /**
     * Dubliuotą prenumeratą atšaukia iškart, be sąskaitos ir be proporcijų, ir grąžina visus už ją sumokėtus pinigus (D-491).
     * Kartojimas saugus: jau atšaukta nebeatšaukiama, jau grąžinta nebegrąžinama. Grąžina, ar kas nors buvo grąžinta.
     *
     * @throws PaymentGatewayFailed
     */
    public function cancelDuplicateSubscription(string $subscriptionId): bool;
}
