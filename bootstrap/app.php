<?php

use App\Http\Api\ApiError;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\HelpHostGate;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Saugos antraštės visiems atsakymams, įskaitant administravimą ir klaidų puslapius. CanonicalHost – po jų, kad
        // antraštės būtų ir peradresavimuose tarp dviejų domenų, ir prieš HandleCors: kitaip šis pats atsakytų į OPTIONS
        // galerijų domene, kur viskas, kas ne GET/HEAD, – 404. HelpHostGate prieš HandleCors dėl to paties pagalbos serveryje.
        $middleware->replace(HandleCors::class, [SecurityHeaders::class, CanonicalHost::class, HelpHostGate::class, HandleCors::class]);

        // Kalba (svečio ar pagal adresą) nustatoma po slapukų iššifravimo, bet prieš CSRF tikrinimą ir
        // throttle:signed-links, kad 419 ir 429 atsakymai galerijoje išeitų pasirinkta kalba.
        $middleware->prependToPriorityList(ShareErrorsFromSession::class, SetLocale::class);

        // API tokenas tikrinamas prieš ieškant albumo: be tokeno visada 401, ar albumas yra, ar ne.
        $middleware->prependToPriorityList(SubstituteBindings::class, AuthenticateApiToken::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Laikinas galerijos slaptažodis po klaidingos formos negrįžta į sesiją atviru tekstu (kaip „password“).
        // Administratoriaus TOTP kodas (prisijungimas, veiksmo patvirtinimas) ir atsisiuntimo PIN – taip pat.
        $exceptions->dontFlash(['temporary_password', 'code', 'pin']);

        // API atsako savo formatu (docs/api.md), todėl jo taisyklės eina pirmos.
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->is('api/*')
            ? ApiError::json('rate_limited', 429, headers: $e->getHeaders())
            : null);
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? ApiError::json('not_found', 404)
            : null);
        $exceptions->render(fn (MethodNotAllowedHttpException $e, Request $request) => $request->is('api/*')
            ? ApiError::json('method_not_allowed', 405, headers: $e->getHeaders())
            : null);

        $exceptions->render(fn (ValidationException $e, Request $request) => $request->is('api/*')
            ? ApiError::json('invalid_request', 422, extra: ['fields' => array_keys($e->errors())])
            : null);

        // 429 JSON užklausoms (įkėlimas, nuotraukos išsaugojimas) – lietuviškai, kaip errors/429 puslapis.
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->expectsJson()
            ? response()->json(['message' => __('ftdsk.errors.too_many_requests.text')], 429, $e->getHeaders())
            : null);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
