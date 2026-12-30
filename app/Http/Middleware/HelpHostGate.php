<?php

namespace App\Http\Middleware;

use App\Support\HelpHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pagalbos serverio vartai: globalus, todėl veikia prieš maršrutizaciją ir CORS. Taisyklė – HelpHost::guard. */
class HelpHostGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (HelpHost::is($request)) {
            HelpHost::guard($request);
        }

        return $next($request);
    }
}
