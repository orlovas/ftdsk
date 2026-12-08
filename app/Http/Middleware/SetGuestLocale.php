<?php

namespace App\Http\Middleware;

use App\Http\GuestLocale;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nustato svečio kalbą tik galerijos maršrutuose ir po atsakymo grąžina ankstesnę lokalę.
 */
final class SetGuestLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = GuestLocale::resolve($request);

        $previousApp = App::getLocale();
        $previousCarbon = Carbon::getLocale();
        $previousNumber = Number::defaultLocale();

        App::setLocale($locale);
        Carbon::setLocale($locale);
        Number::useLocale($locale);

        try {
            return $next($request);
        } finally {
            App::setLocale($previousApp);
            Carbon::setLocale($previousCarbon);
            Number::useLocale($previousNumber);
        }
    }
}
