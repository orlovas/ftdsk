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
 *
 * Mirusi (`canceled`, `incomplete_expired`) arba neapmokėta (`incomplete`) užrašytoji prenumerata niekada nenugali gyvos:
 * naujoji ją pakeičia. `incomplete` uždaroma per cancelDuplicateSubscription (už neapmokėtą grąžinti nėra ko; jei per TOCTOU
 * langą ji vis tiek spėjo apsimokėti – pinigai grąžinami ir siunčiamas įspėjimas operatoriui).
 * Stripe klaida meta išimtį ir įvykis bus pakartotas; žinutėje – tik prenumeratų id ir intervalai (Q-091).
 */
final class DuplicateSubscriptions
{
    public function __construct(private readonly PaymentGateway $gateway, private readonly AlertSender $alerts) {}

    public function resolve(Account $account, WebhookEvent $event, string $subscriptionId): void
    {
        $incomingStatus = $event->string('status');

        if ($incomingStatus === null || ! in_array($incomingStatus, SubscriptionHandler::ESTABLISHED, true)) {
            return;
        }

        $created = $event->int('created');

        // Sprendimas, kurią prenumeratą atšaukti ir už kurią grąžinti pinigus, nesiremia numatyta reikšme: nėra `created` – nieko.
        if ($created === null) {
            Log::warning('Stripe subscription event has no created time: duplicate check skipped.', ['event' => $event->id]);

            return;
        }

        $stored = (string) $account->stripe_subscription_id;
        $snapshot = $this->gateway->subscriptionSnapshot($stored);
        $storedStatus = $snapshot->status ?? $account->subscription_status;

        if (in_array($storedStatus, SubscriptionHandler::DEAD, true)) {
            $this->replace($account, $event, $subscriptionId);
            $account->save();

            return;
        }

        if ($storedStatus === 'incomplete') {
            $refunded = $this->gateway->cancelDuplicateSubscription($stored);
            $this->replace($account, $event, $subscriptionId);
            $account->save();

            if ($refunded) {
                $this->alerts->send(
                    'Dubliuota Stripe prenumerata '.$stored.' atšaukta, pinigai grąžinti. Ji buvo incomplete, bet spėjo apsimokėti: patikrink, ar išduota sąskaita.',
                    'Could not deliver the duplicate subscription alert.',
                    ['subscription' => $stored],
                );
            }

            return;
        }

        $storedIsEarlier = $snapshot->created <= $created;
        $extra = $storedIsEarlier ? $subscriptionId : $stored;
        $refunded = $this->gateway->cancelDuplicateSubscription($extra);
        $intervalNote = '';

        if (! $storedIsEarlier) {
            $previousInterval = $account->subscription_interval;
            $this->replace($account, $event, $subscriptionId);
            $newInterval = $account->subscription_interval;
            $account->save();

            if ($previousInterval !== null && $newInterval !== $previousInterval) {
                $intervalNote = ' Skirtingi intervalai ('.$previousInterval.' → '.($newInterval ?? 'nežinomas').'): patikrink plan_until.';
            }
        } elseif ($snapshot->status !== null && $account->subscription_status !== $snapshot->status) {
            $account->subscription_status = $snapshot->status;
            $account->save();
        }

        $this->alerts->send(
            'Dubliuota Stripe prenumerata '.$extra.' atšaukta'.($refunded ? ', pinigai grąžinti' : '').'.'
            .($storedIsEarlier ? '' : ' Ji jau buvo užrašyta paskyroje: patikrink, ar išduota sąskaita (kreditinė – withdrawal-refund).'.$intervalNote),
            'Could not deliver the duplicate subscription alert.',
            ['subscription' => $extra],
        );
    }

    private function replace(Account $account, WebhookEvent $event, string $subscriptionId): void
    {
        $account->stripe_customer_id = $event->string('customer') ?? $account->stripe_customer_id;
        $account->stripe_subscription_id = $subscriptionId;
        $account->subscription_status = $event->string('status') ?? $account->subscription_status;
        $account->subscription_interval = SubscriptionHandler::intervalFrom($event);
        SubscriptionHandler::mirrorCancel($event, $account);
    }
}
