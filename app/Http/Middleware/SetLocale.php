<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Viešų puslapių (pradinio, galerijos, teisinių, /pranesti, /registracija, /invite, /login) kalba (Locales::resolve): pagal
 * adresą arba svečio slapuką ir Accept-Language.
 * bootstrap/app.php stato jį prieš ThrottleRequests, kad 429 atsakymai išeitų svečio kalba. Kabinetui – SetAccountLocale
 * (jis priešingai nei šis turi eiti po AuthenticateDevice, todėl į prioritetų sąrašą nededamas).
 */
final class SetLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return Locales::within($request, $next);
    }
}
