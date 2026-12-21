<?php

namespace App\Services\Billing;

/**
 * charge.refunded: laikinas operatoriaus perspėjimas iki withdrawal-refund PR (kreditinė sąskaita ir plan_until dar neautomatiniai).
 * Žinutėje – tik grąžinimo ir mokėjimo id, be asmens duomenų (Q-091).
 */
final class RefundHandler implements WebhookHandler
{
    public function __construct(private readonly AfterCommitAlerts $alerts) {}

    public function handle(WebhookEvent $event): void
    {
        $chargeId = $event->string('id') ?? '-';
        $refundId = $event->string('refunds.data.0.id') ?? '-';

        $series = (string) config('ftdsk.billing.credit_note.series');

        $this->alerts->send(
            'Stripe grąžinimas '.$refundId.' (mokėjimas '.$chargeId.'): patikrink, ar reikia kreditinės sąskaitos ('.$series.') ir plan_until.',
            'Could not deliver the refund alert.',
            ['refund' => $refundId, 'charge' => $chargeId],
        );
    }
}
