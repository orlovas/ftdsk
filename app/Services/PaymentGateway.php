<?php

namespace App\Services;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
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
 * Vienintelė siena tarp programos ir mokėjimų tiekėjo (D-482): testuose – Tests\Support\FakePaymentGateway, gamyboje –
 * StripePaymentGateway. Stripe SDK kitur nenaudojamas (tests/Architecture/StripeSdkTest).
 */
interface PaymentGateway
{
    /**
     * Ar adapteris naudoja gyvą Stripe raktą (`sk_live_…` arba `rk_live_…`), kad būtų galima blokuoti juodraštines sąlygas (D-498).
     */
    public function isLive(): bool;

    /**
     * Sukuria arba grąžina tą patį Stripe klientą paskyrai (idempotency key nuo account_id, D-496).
     *
     * @throws PaymentGatewayFailed
     */
    public function ensureCustomer(string $accountId, ?string $email): string;

    /**
     * Užaro visas atidarytas šio Stripe kliento Checkout sesijas prieš kuriant naują (D-496).
     *
     * @throws PaymentGatewayFailed
     */
    public function expireOpenCheckoutSessions(string $customerId): void;

    /**
     * Dabartinė ginčo būsena Stripe pusėje (charge.dispute.created gali ateiti jau uždarytam ginčui, D-495).
     * Null – jei būsenos nėra.
     *
     * @throws PaymentGatewayFailed
     */
    public function disputeStatus(string $disputeId): ?string;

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
     * Kas grąžinta už šį mokėjimą ir kuriai Stripe sąskaitai jis priklauso. Klausiama Stripe, nes charge.refunded įvykyje
     * nei grąžinimų sąrašo, nei sąskaitos nėra.
     *
     * @throws PaymentGatewayFailed
     */
    public function refundsOfCharge(string $chargeId): ChargeRefunds;

    /**
     * Stripe balanso judėjimas nuo $from (imtinai) iki $to (neimtinai), nuo seniausio: mokėjimai su mokesčiais, grąžinimai,
     * išmokėjimai (D-490).
     *
     * @return list<BalanceEntry>
     *
     * @throws PaymentGatewayFailed
     */
    public function balanceEntries(CarbonInterface $from, CarbonInterface $to): array;

    /**
     * Pirmasis prenumeratos mokėjimas, didesnis už 0; null – dar nemokėta.
     *
     * @throws PaymentGatewayFailed
     */
    public function firstPayment(string $subscriptionId): ?FirstPayment;

    /**
     * Grąžina dalį už šią Stripe sąskaitą sumokėtų pinigų, kai vartotojas atsisakė per 14 dienų (D-463). Kartoti saugu: jei už
     * šios prenumeratos atsisakymą jau grąžinta, antrą kartą negrąžinama, net jei suma tuo tarpu pasikeitė.
     *
     * @throws PaymentGatewayFailed
     */
    public function refundWithdrawal(string $stripeInvoiceId, int $amountCents, string $subscriptionId): void;

    /**
     * Kada Stripe sukūrė prenumeratą (unix sekundės) ir jos tikroji būsena: iš dviejų prenumeratų paliekama ankstesnė (D-491).
     *
     * @throws PaymentGatewayFailed
     */
    public function subscriptionSnapshot(string $subscriptionId): SubscriptionSnapshot;

    /**
     * Dubliuotą prenumeratą atšaukia iškart, be sąskaitos ir be proporcijų, ir grąžina visus už ją sumokėtus pinigus (D-491).
     * Kartojimas saugus: jau atšaukta nebeatšaukiama, jau grąžinta nebegrąžinama. Grąžina, ar kas nors buvo grąžinta.
     *
     * @throws PaymentGatewayFailed
     */
    public function cancelDuplicateSubscription(string $subscriptionId): bool;

    /**
     * Kortelė ir suplanuotas intervalo keitimas kabinetui.
     *
     * @throws PaymentGatewayFailed
     */
    public function subscriptionDetails(string $subscriptionId): SubscriptionDetails;

    /**
     * Atšaukia prenumeratą: iškart (bandymo laikotarpiu sąskaita neturi atsirasti) arba laikotarpio pabaigoje (D-267).
     *
     * @throws PaymentGatewayFailed
     */
    public function cancelSubscription(string $subscriptionId, bool $immediately): void;

    /**
     * Atšaukimas laikotarpio pabaigoje atšaukiamas (iki pabaigos).
     *
     * @throws PaymentGatewayFailed
     */
    public function resumeSubscription(string $subscriptionId): void;

    /**
     * Checkout `setup` sesija naujai kortelei (D-493).
     *
     * @throws PaymentGatewayFailed
     */
    public function createCardUpdateSession(CardUpdateRequest $request): CheckoutRedirect;

    /**
     * Baigtos setup sesijos kortelė tampa kliento ir prenumeratos numatytąja. False – SetupIntent dar ne succeeded,
     * prenumerata nesutampa su metadata arba Stripe jos nebeturi (resource_missing): kartoti nereikia.
     *
     * @throws PaymentGatewayFailed
     */
    public function useNewCard(string $setupIntentId, string $customerId, string $subscriptionId): bool;

    /**
     * Intervalas keičiamas einamojo laikotarpio pabaigoje, be proporcijų: iki tol galioja senas.
     *
     * @throws PaymentGatewayFailed
     */
    public function scheduleIntervalChange(string $subscriptionId, string $priceId, BillingInterval $interval): void;

    /**
     * Suplanuotas intervalo keitimas atšaukiamas.
     *
     * @throws PaymentGatewayFailed
     */
    public function revertIntervalChange(string $subscriptionId): void;
}
