<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kabineto kalba iš paskyros (accounts.locale, nenurodyta – numatytoji). Eina po AuthenticateDevice, nes paskyrą ima iš jo
 * įrenginio; todėl NEĖJA į middleware prioritetų sąrašą bootstrap/app.php (jį pertvarkytų prieš AuthenticateDevice).
 */
final class SetAccountLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return Locales::within($request, $next);
    }
}
