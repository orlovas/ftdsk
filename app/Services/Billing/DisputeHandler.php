<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\Invoice;
use App\Services\PaymentGateway;
use Illuminate\Support\Carbon;

/**
 * charge.dispute.created|closed (D-495, docs/billing.md): ginčas dėl kortelės.
 * - Atidarytas (`created`): pirmiausia iš Stripe paimama dabartinė būsena (`disputes->retrieve`). Jei jau uždarytas be nuostolio
 *   (`won`, `warning_closed`, `prevented`) – žyma nededama ir prenumerata neliečiama. Jei `lost` – pralaimėjimo kelias. Kitaip
 *   uždedama `payment_disputed_at`, prenumerata stabdoma laikotarpio pabaigoje (`cancel_at_period_end`), ftdsk+ iki `plan_until`.
 * - Uždarytas (`closed`): `lost` – prenumerata Stripe atšaukiama iškart be grąžinimo, `plan_until` = dabar (`PlanEnder`, D-485),
 *   `payment_disputed_at` lieka (nuima tik operatorius per admin su `ActionLog`). `won`/`warning_closed`/`prevented` – žyma nuimama,
 *   prenumerata lieka atšaukta laikotarpio pabaigoje (klientas gali paspausti „Tęsti“).
 * Paskyra randama pagal mūsų dokumento mokėjimo id (charge arba basil+ payment_intent), kitaip klausiant Stripe (PaymentGateway).
 * Perspėjime – tik ginčo id (Q-091, D-259): jokių paskyros duomenų.
 */
final class DisputeHandler implements WebhookHandler
{
    private const array CLOSED_NO_LOSS = ['won', 'warning_closed', 'prevented'];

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
            $this->opened($account, $disputeId, $event->string('status'));

            return;
        }

        $status = $event->string('status');

        if ($status === 'lost') {
            $this->lost($account, $disputeId);

            return;
        }

        if (in_array($status, self::CLOSED_NO_LOSS, true)) {
            $account->payment_disputed_at = null;
            $account->save();
        }
    }

    private function opened(Account $account, string $disputeId, ?string $eventStatus): void
    {
        $status = $disputeId !== '-' ? ($this->gateway->disputeStatus($disputeId) ?? $eventStatus) : $eventStatus;

        if (in_array($status, self::CLOSED_NO_LOSS, true)) {
            return;
        }

        if ($status === 'lost') {
            $this->lost($account, $disputeId);

            return;
        }

        $account->payment_disputed_at ??= Carbon::now();

        if ($account->stripe_subscription_id !== null && $account->subscription_cancel_at === null) {
            $subStatus = $this->gateway->subscriptionSnapshot($account->stripe_subscription_id)->status;

            // `cancel_at_period_end` galimas tik aktyviai/bandomajai/vėluojančiai prenumeratai; prieš tai nuimame Schedule.
            if (in_array($subStatus, ['active', 'trialing', 'past_due'], true)) {
                $this->gateway->revertIntervalChange($account->stripe_subscription_id);
                $this->gateway->cancelSubscription($account->stripe_subscription_id, false);
                $account->subscription_cancel_at = $account->plan_until ?? Carbon::now();
            } elseif ($subStatus === 'unpaid') {
                $this->gateway->revertIntervalChange($account->stripe_subscription_id);
                $this->gateway->cancelSubscription($account->stripe_subscription_id, true);
                $account->subscription_cancel_at = Carbon::now();
            }
        }

        $account->save();
        $this->alerts->send('Stripe ginčas '.$disputeId.' atidarytas; patikrink prenumeratos būseną Stripe, ftdsk+ iki plan_until.', 'Could not deliver the dispute alert.', ['dispute' => $disputeId]);
    }

    private function lost(Account $account, string $disputeId): void
    {
        $account->payment_disputed_at ??= Carbon::now();

        if ($account->stripe_subscription_id !== null) {
            $subStatus = $this->gateway->subscriptionSnapshot($account->stripe_subscription_id)->status;

            if (! in_array($subStatus, SubscriptionHandler::DEAD, true)) {
                // Prieš tiesioginį atšaukimą nuimame galimą Schedule (mėnuo ↔ metai), kitaip Stripe atsako HTTP 400.
                $this->gateway->revertIntervalChange($account->stripe_subscription_id);
                $this->gateway->cancelSubscription($account->stripe_subscription_id, true);
            }

            $account->stripe_subscription_id = null;
            $account->subscription_status = 'canceled';
            $account->subscription_cancel_at = null;
            $account->subscription_interval = null;
        }

        $this->ender->endNow($account);
        $account->save();
        $this->alerts->send('Stripe ginčas '.$disputeId.' pralaimėtas; prenumerata atšaukta ir plan_until baigtas, patikrink kreditinę sąskaitą.', 'Could not deliver the lost dispute alert.', ['dispute' => $disputeId]);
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
