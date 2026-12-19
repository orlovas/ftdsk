<?php

namespace App\Services\Billing;

/**
 * Vieno tipo Stripe įvykio apdorotojas (docs/billing.md). Kviečiamas StripeEventProcessor tos pačios transakcijos viduje, kurioje
 * įvykis pažymimas apdorotu: išmetus išimtį, nieko neįrašoma, o Stripe atsiųs įvykį vėl. Apdorotojas turi būti saugus
 * pakartoti ir nepriklausyti nuo įvykių tvarkos (Stripe jos negarantuoja).
 */
interface WebhookHandler
{
    public function handle(WebhookEvent $event): void;
}
