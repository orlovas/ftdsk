<?php

namespace App\Services\Billing;

use App\Enums\InvoiceKind;
use App\Models\Invoice;
use App\Services\InvoiceIssuer;
use App\Services\PaymentGateway;
use InvalidArgumentException;

/**
 * charge.refunded: kiekvienam mokėjimo grąžinimui – mūsų kreditinis dokumentas (D-463, D-497, ToS 5.7), kad ir kas jį pradėjo:
 * dublio atšaukimas (D-491) ar operatorius Stripe Dashboard. Įvykis tik pažadina: grąžinimai skaitomi iš Stripe, o vienam
 * grąžinimui dokumentas išduodamas kartą (stripe_refund_id), todėl pakartoti ir susikeitę vietomis įvykiai nieko nedubliuoja.
 *
 * Mokėjimui, kuriam mūsų sąskaitos nėra, taisyti nėra ko: tik žinutė operatoriui. plan_until čia nejudinamas.
 * Žinutėje – tik Stripe id ir dokumento numeris, be asmens duomenų (Q-091).
 */
final class RefundHandler implements WebhookHandler
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly InvoiceIssuer $issuer,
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
            try {
                $credit = $this->issuer->credit($original, $refund);
            } catch (InvalidArgumentException) {
                // Pakartotas įvykis duotų tą patį, o klaida sulaikytų ir kitų grąžinimų dokumentus: sprendžia žmogus.
                $this->alert('Stripe grąžinimas '.$refund->id.' (mokėjimas '.$chargeId.'): netelpa į sąskaitą '.$original->full_number.', kreditinė neišrašyta. Pasitark su buhalteriu.', $chargeId);

                continue;
            }

            if ($credit !== null) {
                $this->alert('Stripe grąžinimas '.$refund->id.' (mokėjimas '.$chargeId.'): išrašyta kreditinė '.$credit->full_number.' sąskaitai '.$original->full_number.'. Patikrink plan_until.', $chargeId);
            }
        }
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
