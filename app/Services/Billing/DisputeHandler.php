<?php

namespace App\Services\Billing;

use App\Alerts\AlertSender;
use App\Models\Account;
use App\Models\Invoice;
use App\Services\PaymentGateway;
use Illuminate\Support\Carbon;

/**
 * charge.dispute.created|closed (docs/billing.md): ginčas dėl kortelės. Atidarytas – payment_disputed_at ir perspėjimas
 * operatoriui; ftdsk+ automatiškai neišjungiamas. Uždarytas laimėjus ar be nuostolio – žyma nuimama; pralaimėjus – neapmokėjimo
 * kelias (PlanEnder). Paskyra randama pagal mūsų dokumento mokėjimo id, o jei jo nėra (basil sąskaitos be charge) – klausiant
 * Stripe (PaymentGateway); Stripe klaida meta išimtį, todėl įvykis bus pakartotas. Rasti nepavyko – tik perspėjimas operatoriui.
 * Perspėjime – tik ginčo id (Q-091, D-259): jokių paskyros duomenų.
 */
final class DisputeHandler implements WebhookHandler
{
    public function __construct(
        private readonly BillingAccounts $accounts,
        private readonly PlanEnder $ender,
        private readonly PaymentGateway $gateway,
        private readonly AlertSender $alerts,
    ) {}

    public function handle(WebhookEvent $event): void
    {
        $disputeId = $event->string('id') ?? '-';
        $account = $this->account($event->string('charge'));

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
        } else {
            $account->payment_disputed_at = null;
        }

        $account->save();
    }

    private function account(?string $chargeId): ?Account
    {
        if ($chargeId === null) {
            return null;
        }

        $accountId = Invoice::query()->where('stripe_charge_id', $chargeId)->value('account_id');
        $customer = $accountId === null ? $this->gateway->customerOfCharge($chargeId) : null;

        return $this->accounts->lock($customer, null, is_string($accountId) ? $accountId : null);
    }
}
