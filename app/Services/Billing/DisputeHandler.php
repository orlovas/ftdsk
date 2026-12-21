<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\Invoice;
use App\Services\PaymentGateway;
use Illuminate\Support\Carbon;

/**
 * charge.dispute.created|closed (docs/billing.md): ginčas dėl kortelės. Atidarytas – payment_disputed_at ir perspėjimas
 * operatoriui; ftdsk+ automatiškai neišjungiamas. Uždarytas laimėjus ar be nuostolio – žyma nuimama; pralaimėjus – neapmokėjimo
 * kelias (PlanEnder), žyma lieka kaip pėdsakas, o operatoriui siunčiamas priminimas patikrinti prenumeratos atšaukimą Stripe.
 * Paskyra randama pagal mūsų dokumento mokėjimo id (charge arba basil+ payment_intent), kitaip klausiant Stripe (PaymentGateway).
 * Perspėjime – tik ginčo id (Q-091, D-259): jokių paskyros duomenų.
 */
final class DisputeHandler implements WebhookHandler
{
    public function __construct(
        private readonly BillingAccounts $accounts,
        private readonly PlanEnder $ender,
        private readonly PaymentGateway $gateway,
        private readonly AfterCommitAlerts $alerts,
    ) {}

    public function handle(WebhookEvent $event): void
    {
        $disputeId = $event->string('id') ?? '-';
        $account = $this->account($event->string('charge'), $event->string('payment_intent'));

        if ($account === null) {
            $this->alerts->send('Stripe ginčas '.$disputeId.': paskyros nepavyko rasti, žiūrėk Stripe.', 'Could not deliver the unknown dispute alert.', ['dispute' => $disputeId]);

            return;
        }

        if ($event->type === 'charge.dispute.created') {
            $account->payment_disputed_at ??= Carbon::now();
            $account->save();
            $this->alerts->send('Stripe ginčas '.$disputeId.' atidarytas; ftdsk+ nenuimtas, žiūrėk Stripe.', 'Could not deliver the dispute alert.', ['dispute' => $disputeId]);

            return;
        }

        if ($event->string('status') === 'lost') {
            $this->ender->endNow($account);
            $this->alerts->send('Stripe ginčas '.$disputeId.' pralaimėtas; plan_until baigtas, patikrink prenumeratos atšaukimą Stripe ir kreditinę sąskaitą.', 'Could not deliver the lost dispute alert.', ['dispute' => $disputeId]);
        } else {
            $account->payment_disputed_at = null;
        }

        $account->save();
    }

    private function account(?string $chargeId, ?string $paymentIntentId): ?Account
    {
        $references = array_values(array_filter([$chargeId, $paymentIntentId], static fn (?string $v): bool => $v !== null));

        if ($references === []) {
            return null;
        }

        $accountId = Invoice::query()->whereIn('stripe_charge_id', $references)->value('account_id');
        $customer = $accountId === null && $chargeId !== null ? $this->gateway->customerOfCharge($chargeId) : null;

        return $this->accounts->lock($customer, null, is_string($accountId) ? $accountId : null);
    }
}
