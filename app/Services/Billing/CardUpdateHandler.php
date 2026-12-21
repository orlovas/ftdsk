<?php

namespace App\Services\Billing;

use App\Services\PaymentGateway;
use Illuminate\Support\Facades\Log;

/**
 * checkout.session.completed: tik `setup` sesija (kortelės keitimas, D-493). Nauja kortelė tampa kliento ir prenumeratos
 * numatytąja per Stripe (PaymentGateway); mes kortelės duomenų nematome ir nesaugome. Prenumeratos pirkimo sesija čia ignoruojama:
 * apmokėjimą patvirtina invoice.paid. Nežinomas klientas ar paskyra be prenumeratos – nieko.
 */
final class CardUpdateHandler implements WebhookHandler
{
    public function __construct(private readonly BillingAccounts $accounts, private readonly PaymentGateway $gateway) {}

    public function handle(WebhookEvent $event): void
    {
        $customer = $event->string('customer');
        $intent = $event->string('setup_intent');

        if ($event->string('mode') !== 'setup' || $customer === null || $intent === null) {
            return;
        }

        $account = $this->accounts->lock($customer, null, null);

        if ($account === null || $account->stripe_subscription_id === null) {
            return;
        }

        if (! $this->gateway->useNewCard($intent, $customer, $account->stripe_subscription_id)) {
            Log::warning('Stripe card update skipped (intent not succeeded, subscription mismatch, or missing).', ['event' => $event->id]);
        }
    }
}
