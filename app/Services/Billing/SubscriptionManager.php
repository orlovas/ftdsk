<?php

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Exceptions\SubscriptionActionNotAvailable;
use App\Models\Account;
use App\Services\CheckoutPlanner;
use App\Services\PaymentGateway;
use App\Support\CardUpdateRequest;
use App\Support\CheckoutRedirect;
use App\Support\Locales;
use Illuminate\Support\Carbon;

/**
 * Prenumeratos valdymas kabinete (billing-cabinet): atšaukti, atnaujinti, keisti kortelę, mėnuo ↔ metai. Visi Stripe veiksmai
 * eina per PaymentGateway. Planas (plan_until) čia nejudinamas niekada: jį kelia tik vebhukas apmokėjus (docs/billing.md).
 *
 * - Atšaukimas (D-267): po apmokėjimo – cancel_at_period_end, plan_until lieka (ftdsk+ veikia iki apmokėto laikotarpio pabaigos).
 *   Bandymo laikotarpiu (trialing) – iškart: taip pirmo pratęsimo sąskaita negali atsirasti, o plano dar nėra ką saugoti.
 *   subscription_cancel_at užrašomas iškart, kad vėlesnis customer.subscription.deleted būtų atpažintas kaip kliento atšaukimas.
 * - Atnaujinimas – tik kol pabaiga nepasiekta ir ne iš bandymo laikotarpio (ten prenumerata jau baigta).
 * - Intervalo keitimas – tik apmokėtai, neatšauktai prenumeratai; Price pagal CheckoutPlanner (pakviestiems kaina išlieka, D-269).
 * Būsena, kuriai veiksmas netinka, – SubscriptionActionNotAvailable; Stripe klaida – PaymentGatewayFailed ir nieko nepakeista.
 */
final class SubscriptionManager
{
    private const array CANCELLABLE = ['trialing', 'active', 'past_due', 'unpaid'];

    public function __construct(private readonly PaymentGateway $gateway, private readonly CheckoutPlanner $planner) {}

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    public function cancel(Account $account): void
    {
        $id = $this->liveId($account);

        if ($account->subscription_cancel_at !== null) {
            throw new SubscriptionActionNotAvailable('The subscription is already cancelled.');
        }

        // Neapmokėtai (unpaid) ir bandomajai prenumeratai pinigų laukti nėra ko – atšaukiama iškart.
        $immediately = in_array($account->subscription_status, ['trialing', 'unpaid'], true);

        // Suplanuotas mėnuo ↔ metai kabo ant prenumeratos kaip Schedule; prieš atšaukiant jis nuimamas, kad cancel_at_period_end
        // nesiremtų į fazę, kuri po atšaukimo niekada neįvyks.
        if (! $immediately) {
            $this->gateway->revertIntervalChange($id);
        }

        $this->gateway->cancelSubscription($id, $immediately);

        $account->subscription_cancel_at = $immediately ? Carbon::now() : ($account->plan_until ?? Carbon::now());
        $account->save();
    }

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    public function resume(Account $account): void
    {
        $id = $this->liveId($account);

        if ($account->subscription_cancel_at === null || $account->subscription_status === 'trialing' || $account->plan_until === null || $account->plan_until->isPast()) {
            throw new SubscriptionActionNotAvailable('The cancellation cannot be taken back.');
        }

        $this->gateway->resumeSubscription($id);

        $account->subscription_cancel_at = null;
        $account->save();
    }

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    public function cardUpdate(Account $account, string $successUrl, string $cancelUrl): CheckoutRedirect
    {
        $id = $this->liveId($account);

        if ($account->stripe_customer_id === null) {
            throw new SubscriptionActionNotAvailable('The account has no Stripe customer.');
        }

        return $this->gateway->createCardUpdateSession(new CardUpdateRequest(
            (string) $account->id,
            $account->stripe_customer_id,
            $id,
            $successUrl,
            $cancelUrl,
            Locales::ofAccount($account) ?? Locales::default(),
        ));
    }

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    public function changeInterval(Account $account, BillingInterval $interval): void
    {
        $id = $this->liveId($account);

        if ($account->subscription_status !== 'active' || $account->subscription_cancel_at !== null || $account->subscription_interval === $interval->value) {
            throw new SubscriptionActionNotAvailable('The interval cannot be changed now.');
        }

        $this->gateway->scheduleIntervalChange($id, $this->planner->priceId($account, $interval), $interval);
    }

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    public function revertIntervalChange(Account $account): void
    {
        $this->gateway->revertIntervalChange($this->liveId($account));
    }

    private function liveId(Account $account): string
    {
        if ($account->stripe_subscription_id === null || ! in_array($account->subscription_status, self::CANCELLABLE, true)) {
            throw new SubscriptionActionNotAvailable('The account has no live subscription.');
        }

        return $account->stripe_subscription_id;
    }
}
