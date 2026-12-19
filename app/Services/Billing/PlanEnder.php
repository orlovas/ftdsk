<?php

namespace App\Services\Billing;

use App\Models\Account;
use Illuminate\Support\Carbon;

/**
 * Neapmokėjimo kelias (D-485): tarifas baigiasi dabar, o likusį darbą atlieka kasdienis ftdsk:expire-plans (Free, RAW terminas
 * per Account). Čia nieko nekeičiama tiesiogiai – tik plan_until; ftdsk+ be pabaigos (sutarta ranka) lieka.
 */
final class PlanEnder
{
    public function endNow(Account $account): void
    {
        if ($account->plan_until !== null && $account->plan_until->isFuture()) {
            $account->plan_until = Carbon::now();
        }
    }
}
