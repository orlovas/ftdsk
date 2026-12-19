<?php

namespace App\Services\Billing;

use App\Models\StripeEvent;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Kiekvienas Stripe įvykis apdorojamas vieną kartą (docs/billing.md, `stripe_events`). Eilutė (id, tipas, gavimo laikas) įrašoma
 * pirmiausia ir lieka, net jei apdorojimas nukrenta: processed_at tada null, o Stripe atsiųs įvykį vėl. Apdorotojas ir
 * processed_at rašomi vienoje transakcijoje po eilutės užrakto, todėl du vienalaikiai pristatymai neįvykdo to paties dukart.
 *
 * Nežinomi tipai (nėra config ftdsk.billing.webhook_handlers) tik užrašomi kaip apdoroti, be turinio. Gyvo režimo įvykiai
 * nevykdomi ir nežymimi apdorotais, kol ftdsk.billing.allow_live_events išjungta (kol kas tik Stripe test režimas): įjungus juos
 * bus galima pakartoti iš Stripe.
 */
final class StripeEventProcessor
{
    public function __construct(private readonly Container $container) {}

    public function process(WebhookEvent $event): void
    {
        DB::table('stripe_events')->insertOrIgnore([
            'id' => $event->id,
            'type' => $event->type,
            'received_at' => Carbon::now(),
        ]);

        DB::transaction(function () use ($event): void {
            $row = StripeEvent::query()->lockForUpdate()->find($event->id);

            if ($row === null || $row->processed_at !== null) {
                return;
            }

            if ($event->live && ! config('ftdsk.billing.allow_live_events')) {
                return;
            }

            $this->handler($event->type)?->handle($event);

            $row->processed_at = Carbon::now();
            $row->save();
        });
    }

    private function handler(string $type): ?WebhookHandler
    {
        $map = config('ftdsk.billing.webhook_handlers');
        $class = is_array($map) ? ($map[$type] ?? null) : null;

        if ($class === null) {
            return null;
        }

        $handler = is_string($class) ? $this->container->make($class) : null;

        if (! $handler instanceof WebhookHandler) {
            throw new LogicException('A webhook handler must implement WebhookHandler: '.$type);
        }

        return $handler;
    }
}
