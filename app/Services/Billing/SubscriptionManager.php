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
use Illuminate\Support\Facades\DB;

/**
 * Prenumeratos valdymas kabinete (billing-cabinet): atšaukti, atnaujinti, keisti kortelę, mėnuo ↔ metai. Visi Stripe veiksmai
 * eina per PaymentGateway. Planas (plan_until) čia nejudinamas niekada: jį kelia tik vebhukas apmokėjus (docs/billing.md).
 *
 * - Atšaukimas (D-267): po apmokėjimo – cancel_at_period_end, plan_until lieka (ftdsk+ veikia iki apmokėto laikotarpio pabaigos).
 *   Bandymo laikotarpiu (trialing) ir neapmokėtai (unpaid) – iškart. subscription_cancel_at užrašomas iškart.
 * - Atnaujinimas – tik kol pabaiga nepasiekta ir ne iš trialing ar unpaid (ten prenumerata jau baigta Stripe pusėje).
 * - Intervalo keitimas – tik apmokėtai, neatšauktai prenumeratai be jau suplanuoto keitimo; Price pagal CheckoutPlanner (D-269).
 * Veiksmai cancel/resume/changeInterval užrakina paskyros eilutę transakcijoje nuo dvigubo paspaudimo.
 */
final class SubscriptionManager
{
    public const array CANCELLABLE = ['trialing', 'active', 'past_due', 'unpaid'];

    public function __construct(private readonly PaymentGateway $gateway, private readonly CheckoutPlanner $planner, private readonly Renewal $renewal) {}

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    public function cancel(Account $account): void
    {
        DB::transaction(function () use ($account): void {
            $locked = $this->lock($account);
            $id = $this->liveId($locked);

            if ($locked->subscription_cancel_at !== null) {
                throw new SubscriptionActionNotAvailable('The subscription is already cancelled.');
            }

            // Neapmokėtai (unpaid) ir bandomajai prenumeratai pinigų laukti nėra ko – atšaukiama iškart.
            $immediately = in_array($locked->subscription_status, ['trialing', 'unpaid'], true);

            // Suplanuotas mėnuo ↔ metai kabo ant prenumeratos kaip Schedule; prieš atšaukiant jis nuimamas, kad cancel_at_period_end
            // nesiremtų į fazę, kuri po atšaukimo niekada neįvyks.
            if (! $immediately) {
                $this->gateway->revertIntervalChange($id);
            }

            $this->gateway->cancelSubscription($id, $immediately);

            $locked->subscription_cancel_at = $immediately ? Carbon::now() : ($locked->plan_until ?? Carbon::now());
            $locked->save();
        });
    }

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    public function resume(Account $account): void
    {
        DB::transaction(function () use ($account): void {
            $locked = $this->lock($account);
            $id = $this->liveId($locked);

            // Pabaiga jau atėjo (atšaukta iškart) – Stripe tokios nebetęsia, nors customer.subscription.deleted dar negautas.
            if ($locked->subscription_cancel_at?->isFuture() !== true
                || $locked->payment_disputed_at !== null
                || in_array($locked->subscription_status, ['trialing', 'unpaid'], true)
                || $locked->plan_until === null
                || $locked->plan_until->isPast()) {
                throw new SubscriptionActionNotAvailable('The cancellation cannot be taken back.');
            }

            $this->gateway->resumeSubscription($id);

            $locked->subscription_cancel_at = null;
            $locked->save();
        });

        $this->renewal->remindIfLate($account->refresh());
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

        $this->gateway->expireOpenCheckoutSessions($account->stripe_customer_id);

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
        DB::transaction(function () use ($account, $interval): void {
            $locked = $this->lock($account);
            $id = $this->liveId($locked);

            if ($locked->subscription_status !== 'active' || $locked->subscription_cancel_at !== null || $locked->subscription_interval === $interval->value) {
                throw new SubscriptionActionNotAvailable('The interval cannot be changed now.');
            }

            if ($this->gateway->subscriptionDetails($id)->pendingPriceId !== null) {
                throw new SubscriptionActionNotAvailable('An interval change is already scheduled.');
            }

            $this->gateway->scheduleIntervalChange($id, $this->planner->priceId($locked, $interval), $interval);
        });
    }

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    public function revertIntervalChange(Account $account): void
    {
        $this->gateway->revertIntervalChange($this->liveId($account));
        $this->renewal->remindIfLate($account);
    }

    private function lock(Account $account): Account
    {
        return Account::query()->lockForUpdate()->findOrFail($account->id);
    }

    private function liveId(Account $account): string
    {
        if ($account->stripe_subscription_id === null || ! in_array($account->subscription_status, self::CANCELLABLE, true)) {
            throw new SubscriptionActionNotAvailable('The account has no live subscription.');
        }

        return $account->stripe_subscription_id;
    }
}
