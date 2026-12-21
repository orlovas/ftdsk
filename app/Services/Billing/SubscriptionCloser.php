<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Services\PaymentGateway;

/**
 * Prenumerata ir ftdsk+ baigiasi dabar, nelaukiant apmokėto laikotarpio pabaigos: pralaimėtas ginčas (D-495) arba vartotojo
 * atsisakymas per 14 dienų (D-463). Kartoti saugu: jau atšaukta Stripe prenumerata antrą kartą neatšaukiama. Paskyros
 * eilutę užrakina ir įrašo kviečiantysis; tolesnis kelias – įprastas ftdsk:expire-plans.
 */
final class SubscriptionCloser
{
    public function __construct(private readonly PaymentGateway $gateway, private readonly PlanEnder $ender) {}

    public function closeNow(Account $account): void
    {
        if ($account->stripe_subscription_id !== null) {
            $this->cancelNow($account->stripe_subscription_id);

            $account->stripe_subscription_id = null;
            $account->subscription_status = 'canceled';
            $account->subscription_cancel_at = null;
            $account->subscription_interval = null;
        }

        $this->ender->endNow($account);
    }

    /** Tik Stripe pusė: paskyros neliečia. */
    public function cancelNow(string $subscriptionId): void
    {
        if (in_array($this->gateway->subscriptionSnapshot($subscriptionId)->status, SubscriptionHandler::DEAD, true)) {
            return;
        }

        // Prieš tiesioginį atšaukimą nuimame galimą Schedule (mėnuo ↔ metai), kitaip Stripe atsako HTTP 400.
        $this->gateway->revertIntervalChange($subscriptionId);
        $this->gateway->cancelSubscription($subscriptionId, true);
    }
}
