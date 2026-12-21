<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pirkimo ekranai (/app/billing*) uždaryti žmonėms, kol Sergej neįjungė FTDSK_BILLING_ENABLED (D-492): tekstas apie atšaukimą
 * žada tai, ko dar nėra, kol nesujungtas billing-cabinet. Vebhuko maršrutas šios vėliavos nenaudoja: test režimo įvykiai
 * turi būti apdorojami ir išjungus pirkimą.
 */
final class EnsureBillingEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('ftdsk.billing.enabled'), 404);

        return $next($request);
    }
}
