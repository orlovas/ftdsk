<?php

namespace App\Http\Controllers;

use App\Services\Billing\StripeEventProcessor;
use App\Services\Billing\WebhookEvent;
use App\Support\StripeSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Vienintelis Stripe vebhuko įėjimas (POST /api/stripe/webhook, D-487): be sesijos, slapukų ir CSRF; įleidžia tik parašas
 * (StripeSignature) pagal žalią kūną. Čia tik priėmimas ir išskaidymas; kas nutinka su paskyra – apdorotojai pagal tipą
 * (config ftdsk.billing.webhook_handlers), kiekvienas įvykis vieną kartą (StripeEventProcessor).
 *
 * Atsakymai: 400 – parašas netinka ar kūnas ne įvykis; 413 – per didelis kūnas; 500 – apdorotojas nukrito (Stripe pakartos);
 * 200 – apdorota arba jau buvo apdorota. Vėliava FTDSK_BILLING_ENABLED vebhuko neliečia: test režimo įvykiai turi būti
 * apdorojami ir uždarius pirkimą. Kūnas niekur nerašomas ir į žurnalą nepatenka.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeEventProcessor $processor): Response
    {
        $payload = $request->getContent();

        if (strlen($payload) > (int) config('ftdsk.billing.webhook_max_bytes')) {
            return response('', 413);
        }

        $signature = $request->headers->get('Stripe-Signature', '');

        if (! StripeSignature::verify($payload, (string) $signature, (string) config('ftdsk.billing.stripe_webhook_secret'))) {
            return response('', 400);
        }

        $event = WebhookEvent::fromJson($payload);

        if ($event === null) {
            return response('', 400);
        }

        $processor->process($event);

        return response('', 200);
    }
}
