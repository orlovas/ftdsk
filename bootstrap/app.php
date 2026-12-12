<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\Locales;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Saugos antraštės visiems atsakymams, įskaitant administravimą ir klaidų puslapius.
        $middleware->append(SecurityHeaders::class);

        // Kalba (svečio ar pagal adresą) nustatoma po slapukų iššifravimo, bet prieš throttle:signed-links,
        // kad 429 atsakymai galerijoje išeitų pasirinkta kalba.
        $middleware->prependToPriorityList(ThrottleRequests::class, SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Laikinas galerijos slaptažodis po klaidingos formos negrįžta į sesiją atviru tekstu (kaip „password“).
        // Administratoriaus TOTP kodas (prisijungimas, veiksmo patvirtinimas) – taip pat.
        $exceptions->dontFlash(['temporary_password', 'code']);

        // 429 JSON užklausoms (įkėlimas, nuotraukos išsaugojimas) – lietuviškai, kaip errors/429 puslapis.
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->expectsJson()
            ? response()->json(['message' => __('ftdsk.errors.too_many_requests.text')], 429, $e->getHeaders())
            : null);

        // 419 meta CSRF tikrinimas, ėjęs anksčiau už SetLocale: galerijos svečiui puslapį rodome jo kalba.
        // Kabineto adresai SetLocale neturi ir lieka numatytąja kalba.
        $exceptions->render(function (HttpException $e, Request $request) {
            $guest = in_array(SetLocale::class, $request->route()?->gatherMiddleware() ?? [], true);

            if ($e->getStatusCode() !== 419 || ! $guest || $request->expectsJson()) {
                return null;
            }

            $restore = Locales::activate(Locales::resolve($request));

            try {
                return response(view('errors.419')->render(), 419);
            } finally {
                $restore();
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
