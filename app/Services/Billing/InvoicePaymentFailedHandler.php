<?php

namespace App\Services\Billing;

use App\Enums\Plan;
use App\Jobs\SendBillingNotice;
use Illuminate\Support\Carbon;

/**
 * invoice.payment_failed (D-485): pirmas nesėkmingas pratęsimo bandymas už sąskaitą vieną kartą pratęsia plan_until
 * billing.grace_days dienų (tiek, kiek Stripe dar bando nurašyti). Kiti bandymai nieko nekeičia (attempt_count). Pratęsimas
 * idempotentiškas ir be papildomos lentelės: naujas plan_until = max(dabartinis, naujo laikotarpio pradžia + grace_days);
 * naujo laikotarpio pradžia sutampa su ankstesnio pabaiga, todėl pakartotas įvykis rezultato nekeičia. Pirmas mokėjimas (subscription_create) plano neturi ką
 * pratęsti: plano dar nėra. Kitos nei užrašytoji prenumeratos sąskaita (D-491) ir ftdsk+ be pabaigos nekeičiami.
 * Laiškas klientui (SendBillingNotice) išeina tik kai plan_until iš tiesų pasikeitė, todėl pakartotas įvykis antro laiško nedaro.
 */
final class InvoicePaymentFailedHandler implements WebhookHandler
{
    public function __construct(private readonly BillingAccounts $accounts) {}

    public function handle(WebhookEvent $event): void
    {
        $invoice = StripeInvoice::fromEvent($event);

        if ($invoice === null || $invoice->subscriptionId === null || $invoice->billingReason !== 'subscription_cycle' || $invoice->attemptCount !== 1) {
            return;
        }

        $account = $this->accounts->lock($invoice->customerId, $invoice->subscriptionId, $invoice->metadataAccountId);

        if ($account === null
            || $account->plan_until === null
            || $account->stripe_subscription_id !== $invoice->subscriptionId
            || $account->subscription_cancel_at !== null
            || ! in_array($account->subscription_status, ['active', 'trialing', 'past_due'], true)) {
            return;
        }

        // Be laikotarpio pradžios pratęsti nėra nuo ko: pakartotas įvykis stumtų plan_until dar kartą. Geriau praleisti.
        if ($invoice->periodStart === null) {
            return;
        }

        $until = Carbon::createFromTimestampUTC($invoice->periodStart)->addDays((int) config('ftdsk.billing.grace_days'));

        if ($until->greaterThan($account->plan_until)) {
            $account->plan_until = $until;

            if ($until->isFuture()) {
                $account->plan = Plan::Plus;
            }

            $account->save();
            SendBillingNotice::dispatch($account->id, 'payment_failed')->afterCommit();
        }
    }
}
