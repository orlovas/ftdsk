<?php

namespace App\Services\Billing;

use App\Alerts\AlertSender;
use App\Models\Account;
use App\Services\PaymentGateway;
use Illuminate\Support\Facades\Log;

/**
 * Antra prenumerata iš dviejų skirtukų (D-491): paliekama ankstesnė pagal Stripe `created` (lygiu atveju – jau užrašytoji),
 * kita atšaukiama iškart su pilnu grąžinimu, operatoriui – žinutė. Mūsų sąskaita už perteklių neišduodama (InvoicePaidHandler
 * praleidžia svetimos prenumeratos sąskaitas). Jei perteklius jau buvo užrašytas paskyroje (jo invoice.paid atėjo pirmas) ir
 * sąskaita galėjo būti išduota, kreditinio dokumento nekuriame: tai withdrawal-refund, operatoriui sakoma patikrinti.
 * Stripe klaida meta išimtį ir įvykis bus pakartotas; žinutėje – tik prenumeratų id (Q-091).
 */
final class DuplicateSubscriptions
{
    public function __construct(private readonly PaymentGateway $gateway, private readonly AlertSender $alerts) {}

    public function resolve(Account $account, WebhookEvent $event, string $subscriptionId): void
    {
        $created = $event->int('created');

        // Sprendimas, kurią prenumeratą atšaukti ir už kurią grąžinti pinigus, nesiremia numatyta reikšme: nėra `created` – nieko.
        if ($created === null) {
            Log::warning('Stripe subscription event has no created time: duplicate check skipped.', ['event' => $event->id]);

            return;
        }

        $stored = (string) $account->stripe_subscription_id;
        $storedIsEarlier = $this->gateway->subscriptionCreatedAt($stored) <= $created;
        $extra = $storedIsEarlier ? $subscriptionId : $stored;
        $refunded = $this->gateway->cancelDuplicateSubscription($extra);

        if (! $storedIsEarlier) {
            $account->stripe_subscription_id = $subscriptionId;
            $account->save();
        }

        $this->alerts->send(
            'Dubliuota Stripe prenumerata '.$extra.' atšaukta'.($refunded ? ', pinigai grąžinti' : '').'.'
            .($storedIsEarlier ? '' : ' Ji jau buvo užrašyta paskyroje: patikrink, ar išduota sąskaita (kreditinė – withdrawal-refund).'),
            'Could not deliver the duplicate subscription alert.',
            ['subscription' => $extra],
        );
    }
}
