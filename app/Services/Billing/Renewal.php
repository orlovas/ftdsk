<?php

namespace App\Services\Billing;

use App\Models\Account;

/**
 * Ar ftdsk+ pratęsiamas pats (mokanti prenumerata, klientas neatšaukė): tokiam „ftdsk+ baigiasi“ laiškų nesiunčiame, o metiniam
 * priminimas apie pratęsimą išeina likus billing.renewal_reminder_days (D-292). Atšaukęs, be prenumeratos ar su nepavykusiu mokėjimu (past_due: planas jam tikrai baigsis) gauna įprastus laiškus.
 */
final class Renewal
{
    private const array RENEWING = ['trialing', 'active'];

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
}
