<?php

namespace App\Services\Billing;

use App\Models\Invoice;

/**
 * refund.failed: bankas grąžinimo nepriėmė (kartais po kelių dienų), pinigai liko pas mus. Taisyti programa nieko negali –
 * grąžinti reikia kitu būdu, o išrašytas dokumentas nekeičiamas (D-276), – todėl tik žinutė operatoriui: Stripe id ir
 * dokumento numeris, be asmens duomenų (Q-091).
 */
final class RefundFailedHandler implements WebhookHandler
{
    public function __construct(private readonly AfterCommitAlerts $alerts) {}

    public function handle(WebhookEvent $event): void
    {
        $refundId = $event->string('id');

        if ($refundId === null) {
            return;
        }

        $credit = Invoice::query()->where('stripe_refund_id', $refundId)->first();

        $this->alerts->send(
            'Stripe grąžinimas '.$refundId.' (mokėjimas '.($event->string('charge') ?? '-').') nepavyko: pinigų klientas negavo. Grąžink kitu būdu'
                .($credit === null ? '.' : '; kreditinė '.$credit->full_number.' jau išrašyta, dėl jos pasitark su buhalteriu.'),
            'Could not deliver the failed refund alert.',
            ['refund' => $refundId],
        );
    }
}
