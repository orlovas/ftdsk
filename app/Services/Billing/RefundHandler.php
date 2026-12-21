<?php

namespace App\Services\Billing;

use App\Enums\InvoiceKind;
use App\Models\Account;
use App\Models\Invoice;
use App\Services\InvoiceIssuer;
use App\Services\PaymentGateway;
use App\Support\StripeRefund;
use InvalidArgumentException;

/**
 * charge.refunded: kiekvienam mokėjimo grąžinimui – mūsų kreditinis dokumentas (D-463, D-497, ToS 5.7), kad ir kas jį pradėjo:
 * vartotojo atsisakymas (Withdrawal), dublio atšaukimas (D-491) ar operatorius Stripe Dashboard. Įvykis tik pažadina: grąžinimai skaitomi iš Stripe, o vienam
 * grąžinimui dokumentas išduodamas kartą (stripe_refund_id), todėl pakartoti ir susikeitę vietomis įvykiai nieko nedubliuoja.
 *
 * Mokėjimui, kuriam mūsų sąskaitos nėra, taisyti nėra ko: tik žinutė operatoriui. plan_until čia
 * keičiamas tik vienu atveju – atsisakymui, kuris po grąžinimo nutrūko: prenumerata atšaukiama ir planas baigiasi čia.
 * Žinutėje – tik Stripe id ir dokumento numeris, be asmens duomenų (Q-091).
 */
final class RefundHandler implements WebhookHandler
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly InvoiceIssuer $issuer,
        private readonly SubscriptionCloser $closer,
        private readonly AfterCommitAlerts $alerts,
    ) {}

    public function handle(WebhookEvent $event): void
    {
        $chargeId = $event->string('id');

        if ($chargeId === null) {
            return;
        }

        $found = $this->gateway->refundsOfCharge($chargeId);
        $original = $this->original($found->stripeInvoiceId, [$chargeId, $event->string('payment_intent')]);

        if ($original === null) {
            $refundId = $found->refunds[0]->id ?? $event->string('refunds.data.0.id') ?? '-';
            $this->alert('Stripe grąžinimas '.$refundId.' (mokėjimas '.$chargeId.'): mūsų sąskaitos šiam mokėjimui nėra, kreditinė neišrašyta. Patikrink plan_until; jei sąskaita atsiras vėliau, kreditinė pati neatsiras.', $chargeId);

            return;
        }

        foreach ($found->refunds as $refund) {
            $this->document($original, $refund, $chargeId);
        }
    }

    private function document(Invoice $original, StripeRefund $refund, string $chargeId): void
    {
        $about = 'Stripe grąžinimas '.$refund->id.' (mokėjimas '.$chargeId.'): ';

        try {
            $credit = $this->issuer->credit($original, $refund);

            if ($credit === null) {
                return;
            }

            $done = 'išrašyta kreditinė '.$credit->full_number.' sąskaitai '.$original->full_number.'. ';
        } catch (InvalidArgumentException) {
            // Pakartotas įvykis duotų tą patį, o klaida sulaikytų ir kitų grąžinimų dokumentus: sprendžia žmogus.
            $done = 'netelpa į sąskaitą '.$original->full_number.', kreditinė neišrašyta. Pasitark su buhalteriu. ';
        }

        $this->alert($about.$done.match (true) {
            $refund->withdrawnSubscriptionId === null => 'Patikrink plan_until.',
            $this->finishWithdrawal($original, $refund->withdrawnSubscriptionId) => 'Klientas atsisakė per 14 dienų, ftdsk+ baigtas.',
            default => 'Klientas atsisakė per 14 dienų, bet paskyros nėra arba jos ftdsk+ jau kitas: plan_until neliestas.',
        }, $chargeId);
    }

    /**
     * Įprastai kabinetas jau viską užbaigė ir čia niekas nepasikeičia. Paskyra – pagal sąskaitą, ne pagal prenumeratos id: jei po
     * grąžinimo pirmas atėjo customer.subscription.deleted, id jau išvalytas, o planas dar galioja. Bet be id galiojantis planas
     * gali būti ir naujas (kitas pirkimas, sutarta ranka), todėl baigiamas tik tas, kurį davė ši sąskaita – pagal pabaigos dieną.
     */
    private function finishWithdrawal(Invoice $original, string $subscriptionId): bool
    {
        $account = Account::query()->lockForUpdate()->find($original->account_id);

        if ($account === null || ! in_array($account->stripe_subscription_id, [null, $subscriptionId], true)) {
            return false;
        }

        if ($account->stripe_subscription_id === null && $account->plan_until?->isFuture() === true
            && $account->plan_until->copy()->utc()->toDateString() !== $original->service_to->toDateString()) {
            return false;
        }

        $this->closer->closeNow($account);
        $account->save();

        return true;
    }

    /**
     * Pirma pagal Stripe sąskaitą: mokėjimo id mūsų dokumente gali nebūti (naujesnė Stripe API jo įvykyje nesiunčia).
     *
     * @param  list<string|null>  $references
     */
    private function original(?string $stripeInvoiceId, array $references): ?Invoice
    {
        $invoices = Invoice::query()->where('kind', InvoiceKind::Invoice);

        return ($stripeInvoiceId === null ? null : (clone $invoices)->where('stripe_invoice_id', $stripeInvoiceId)->first())
            ?? $invoices->whereIn('stripe_charge_id', array_values(array_filter($references)))->first();
    }

    private function alert(string $message, string $chargeId): void
    {
        $this->alerts->send($message, 'Could not deliver the refund alert.', ['charge' => $chargeId]);
    }
}
