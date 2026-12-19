<?php

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Enums\Plan;
use App\Models\Account;
use App\Services\InvoiceIssuer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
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

    public function __construct(private readonly BillingAccounts $accounts, private readonly InvoiceIssuer $issuer) {}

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
            Log::warning('Stripe invoice.paid for another subscription than the stored one: no plan change, no document.', ['event' => $event->id]);

            return;
        }

        $account->stripe_customer_id ??= $invoice->customerId;
        $account->stripe_subscription_id ??= $invoice->subscriptionId;

        if ($invoice->amountPaid > 0 && $invoice->periodEnd === null) {
            // Pinigai gauti, o laikotarpio nėra: tylėti negalima – 500, Stripe pakartos, žurnale liks įvykio id.
            throw new RuntimeException('Stripe invoice.paid has a payment but no period: '.$event->id);
        }

        if ($invoice->amountPaid <= 0 || $invoice->periodEnd === null) {
            $account->save();

            return;
        }

        $interval = $this->interval($invoice);
        $end = Carbon::createFromTimestampUTC($invoice->periodEnd);

        // Intervalas keičiamas tik tada, kai šis laikotarpis stumia planą: vėlai atėjęs senas mėnesinis nepaverčia metinio mėnesiniu.
        if ($account->plan_until === null || $end->greaterThan($account->plan_until)) {
            $account->subscription_interval = $interval->value;
        }

        $this->movePlan($account, $end);
        $account->save();

        $this->issuer->issue($account, $invoice, $interval);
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
        foreach (BillingInterval::cases() as $interval) {
            foreach ((array) config('ftdsk.billing.prices.'.$interval->value) as $priceId) {
                if (is_string($priceId) && $priceId !== '' && $priceId === $invoice->priceId) {
                    return $interval;
                }
            }
        }

        $stripe = BillingInterval::tryFrom((string) $invoice->recurringInterval);

        if ($stripe !== null) {
            return $stripe;
        }

        $seconds = (int) $invoice->periodEnd - (int) $invoice->periodStart;

        return $seconds > self::YEARLY_PERIOD_DAYS * 86400 ? BillingInterval::Year : BillingInterval::Month;
    }
}
