<?php

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Jobs\SendBillingNotice;
use App\Models\Account;
use App\Services\PaymentGateway;
use Illuminate\Support\Carbon;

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
     *
     * @throws PaymentGatewayFailed
     */
    public function yearlyAmountCents(Account $account): ?int
    {
        $details = $this->gateway->subscriptionDetails((string) $account->stripe_subscription_id);

        if ($details->pendingPriceId === null) {
            return $details->amountCents ?? BillingInterval::Year->listPriceCents();
        }

        // Neatpažinta kaina laikoma metine: geriau priminti be reikalo, nei nuskaičiuoti neįspėjus.
        return SubscriptionHandler::matchInterval($details->pendingPriceId, null) === BillingInterval::Month
            ? null
            : $details->pendingAmountCents ?? BillingInterval::Year->listPriceCents();
    }

    /**
     * Pratęsimas vėl įsigaliojo (atšauktas perėjimas prie mėnesio arba pats atšaukimas), o priminimo diena jau atėjo ar praėjo:
     * PlanExpirer jos nebekartoja, todėl laiškas išeina dabar. Pasikartoti jis gali, dingti – ne.
     */
    public function remindIfLate(Account $account): void
    {
        $lastDay = Carbon::now()->addDays((int) config('ftdsk.billing.renewal_reminder_days'))->endOfDay();

        if ($this->yearly($account) && $account->plan_until !== null && $account->plan_until->lessThanOrEqualTo($lastDay)) {
            SendBillingNotice::dispatch($account->id, 'renewal');
        }
    }
}
