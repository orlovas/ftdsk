<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nustato užklausos kalbą (Locales::resolve) ir po atsakymo grąžina ankstesnę. Kabineto grupėje eina po AuthenticateDevice,
 * nes paskyrą ima iš jo įrenginio.
 */
final class SetLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $restore = Locales::activate(Locales::resolve($request));

        try {
            return $next($request);
        } finally {
            $restore();
        }
    }
}
