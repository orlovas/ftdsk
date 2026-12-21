<?php

namespace Tests\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pasirašytas Stripe įvykis į tikrą vebhuko maršrutą (StripeWebhookController): testai eina visu keliu – parašas, idempotencija,
 * apdorotojas. Tinklas nekviečiamas. Naudojantis testas turi sustabdyti laiką (Carbon::setTestNow).
 */
trait SendsStripeEvents
{
    private const string WEBHOOK_SECRET = 'whsec_test_only_not_a_real_secret';

    protected function useWebhookSecret(): void
    {
        config([
            'ftdsk.billing.stripe_webhook_secret' => self::WEBHOOK_SECRET,
            'ftdsk.billing.webhook_tolerance_seconds' => 300,
        ]);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return TestResponse<Response>
     */
    protected function stripeEvent(string $type, array $object, ?string $id = null, ?int $created = null): TestResponse
    {
        $body = (string) json_encode([
            'id' => $id ?? 'evt_'.Str::lower(Str::random(14)),
            'object' => 'event',
            'type' => $type,
            'created' => $created ?? Carbon::now()->getTimestamp(),
            'livemode' => false,
            'data' => ['object' => $object],
        ]);
        $at = Carbon::now()->getTimestamp();

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$at.',v1='.hash_hmac('sha256', $at.'.'.$body, self::WEBHOOK_SECRET),
        ], $body);
    }
}
