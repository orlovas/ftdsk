<?php

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Enums\Plan;
use App\Models\Account;
use App\Services\InvoiceIssuer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * invoice.paid (D-459, D-483): plan_until = apmokėto laikotarpio pabaiga ir mūsų sąskaita. Tik čia (ir sąskaitos-apmokėjimo
 * vebhukai) kelia planą: grįžimas iš Checkout niekada.
 *
 * - Ne prenumeratos sąskaita ir nežinoma paskyra – nieko (įspėjimas žurnale be turinio).
 * - Kita to paties paskyros prenumerata nei užrašytoji – nieko: tai antra prenumerata iš dviejų skirtukų (D-491), ją tvarko
 *   customer.subscription.* apdorotojas; čia nei sąskaita, nei plano postūmis.
 * - Nulinė sąskaita (pvz., atidėtas pirmas mokėjimas) plano nejudina ir dokumento nekuria (Q-088).
 * - plan_until tik didėja (didžiausia iš dabartinės ir apmokėtos pabaigos): įvykių tvarka nesvarbi. ftdsk+ be pabaigos
 *   (plan_until null, sutarta ranka) pabaigos negauna. Plus tampa tik jei apmokėtas laikotarpis dar nesibaigęs.
 * - Mūsų sąskaita išduodama toje pačioje transakcijoje (InvoiceIssuer); pakartota ta pati Stripe sąskaita antro dokumento nedaro.
 */
final class InvoicePaidHandler implements WebhookHandler
{
    private const int YEARLY_PERIOD_DAYS = 40;

    public function __construct(
        private readonly BillingAccounts $accounts,
        private readonly InvoiceIssuer $issuer,
        private readonly AfterCommitAlerts $alerts,
    ) {}

    public function handle(WebhookEvent $event): void
    {
        $invoice = StripeInvoice::fromEvent($event);

        if ($invoice === null || $invoice->subscriptionId === null) {
            return;
        }

        $account = $this->accounts->lock($invoice->customerId, $invoice->subscriptionId, $invoice->metadataAccountId);

        if ($account === null) {
            Log::warning('Stripe invoice.paid for an account we do not know.', ['event' => $event->id]);

            return;
        }

        if ($account->stripe_subscription_id !== null && $account->stripe_subscription_id !== $invoice->subscriptionId) {
            // Jei užrašyta mirusi arba neapmokėta `incomplete`, o apmokėta sąskaita jau atėjo už kitą prenumeratą – atsakome 500,
            // kad Stripe pakartotų po customer.subscription.created (nulinė sąskaita repeticijos neverta).
            if ($invoice->amountPaid > 0 && ($account->subscription_status === 'incomplete' || in_array($account->subscription_status, SubscriptionHandler::DEAD, true))) {
                throw new RuntimeException('Stripe invoice.paid arrived before the new subscription replaced the stored one: '.$event->id);
            }

            Log::warning('Stripe invoice.paid for another subscription than the stored one: no plan change, no document.', ['event' => $event->id]);

            return;
        }

        // Mirusi paskyros būsena po deleted: senos prenumeratos invoice.paid neturi jos vėl pririšti (pinigai ir sąskaita lieka).
        // Naujai prenumeratai id pririš jos customer.subscription.created (su aktyvia būsena).
        $dead = $account->stripe_subscription_id === null
            && in_array($account->subscription_status, SubscriptionHandler::DEAD, true);

        $account->stripe_customer_id ??= $invoice->customerId;

        if (! $dead) {
            $account->stripe_subscription_id ??= $invoice->subscriptionId;
        }

        if ($invoice->amountPaid <= 0) {
            $account->save();

            return;
        }

        if ($invoice->periodEnd === null) {
            // Pinigai gauti, o laikotarpio nėra: tylėti negalima – 500, Stripe pakartos, žurnale liks įvykio id.
            throw new RuntimeException('Stripe invoice.paid has a payment but no period: '.$event->id);
        }

        $interval = $this->interval($invoice);
        $end = Carbon::createFromTimestampUTC($invoice->periodEnd);

        // Intervalas keičiamas tik tada, kai šis laikotarpis stumia planą: vėlai atėjęs senas mėnesinis nepaverčia metinio mėnesiniu.
        if ($account->plan_until === null || $end->greaterThan($account->plan_until)) {
            $account->subscription_interval = $interval->value;
        }

        $this->movePlan($account, $end);
        $account->save();

        try {
            $this->issuer->issue($account, $invoice, $interval);
        } catch (InvalidArgumentException $exception) {
            $this->alerts->sendOnRollback(
                'Stripe invoice.paid '.$event->id.' (sąskaita '.$invoice->id.'): sąskaitos išdavimas atmestas (valiuta, laikotarpis arba serija), plan_until neperkeltas; žiūrėk Stripe ir žurnalą.',
                'Could not deliver the invoice issuer alert.',
                ['event' => $event->id, 'invoice' => $invoice->id],
            );

            throw $exception;
        }
    }

    private function movePlan(Account $account, Carbon $end): void
    {
        if ($account->plan === Plan::Plus && $account->plan_until === null) {
            return;
        }

        if ($account->plan_until === null || $end->greaterThan($account->plan_until)) {
            $account->plan_until = $end;
        }

        if ($end->isFuture()) {
            $account->plan = Plan::Plus;
        }
    }

    /**
     * Pagal Price id iš konfigūracijos; jei nežinomas – pagal Stripe nurodytą intervalą; galiausiai pagal laikotarpio ilgį.
     */
    private function interval(StripeInvoice $invoice): BillingInterval
    {
        $matched = SubscriptionHandler::matchInterval($invoice->priceId, $invoice->recurringInterval);

        if ($matched !== null) {
            return $matched;
        }

        if ($invoice->periodStart === null || $invoice->periodEnd === null) {
            return BillingInterval::Month;
        }

        $seconds = $invoice->periodEnd - $invoice->periodStart;

        return $seconds > self::YEARLY_PERIOD_DAYS * 86400 ? BillingInterval::Year : BillingInterval::Month;
    }
}
