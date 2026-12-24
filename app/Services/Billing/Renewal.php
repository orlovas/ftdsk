<?php

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Models\Account;
use App\Services\PaymentGateway;

/**
 * Ar ftdsk+ pratęsiamas pats (mokanti prenumerata, klientas neatšaukė): tokiam „ftdsk+ baigiasi“ laiškų nesiunčiame, o metiniam
 * priminimas apie pratęsimą išeina likus billing.renewal_reminder_days (D-292). Atšaukęs, be prenumeratos ar su nepavykusiu mokėjimu (past_due: planas jam tikrai baigsis) gauna įprastus laiškus.
 */
final class Renewal
{
    private const array RENEWING = ['trialing', 'active'];

    public function __construct(private readonly PaymentGateway $gateway) {}

    public function renews(Account $account): bool
    {
        return $account->stripe_subscription_id !== null
            && $account->subscription_cancel_at === null
            && in_array($account->subscription_status, self::RENEWING, true);
    }

    public function yearly(Account $account): bool
    {
        return $this->renews($account) && $account->subscription_interval === 'year';
    }

    /**
     * Kiek centų nuskaičiuos metinis pratęsimas (ToS 5.4); null – metinio pratęsimo nebus: suplanuotas perėjimas prie mėnesio.
     * Stripe neatsakė – sąrašo kaina, kaip kabinete: priminimas svarbiau už tylą, o sumos šiandien visiems vienodos.
     */
    public function yearlyAmountCents(Account $account): ?int
    {
        try {
            $details = $this->gateway->subscriptionDetails((string) $account->stripe_subscription_id);
        } catch (PaymentGatewayFailed $e) {
            report($e);

            return BillingInterval::Year->listPriceCents();
        }

        return $details->pendingPriceId !== null ? null : $details->amountCents ?? BillingInterval::Year->listPriceCents();
    }
}
