<?php

namespace App\Services\Billing;

use App\Models\Account;

/**
 * Kuriai paskyrai priklauso Stripe įvykis. Ieškoma pagal Stripe klientą, paskui prenumeratą, paskui paskyros id iš
 * prenumeratos metaduomenų (jį dedame kurdami Checkout Session): pirmas sąskaitos įvykis gali ateiti anksčiau už tą, kuris
 * užrašo Stripe id (Stripe tvarkos negarantuoja). Eilutė užrakinama: kviesti reikia transakcijoje (StripeEventProcessor).
 */
final class BillingAccounts
{
    public function lock(?string $customerId, ?string $subscriptionId, ?string $metadataAccountId): ?Account
    {
        foreach (['stripe_customer_id' => $customerId, 'stripe_subscription_id' => $subscriptionId, 'id' => $metadataAccountId] as $column => $value) {
            if ($value === null) {
                continue;
            }

            $account = Account::query()->where($column, $value)->lockForUpdate()->first();

            if ($account !== null) {
                return $account;
            }
        }

        return null;
    }
}
