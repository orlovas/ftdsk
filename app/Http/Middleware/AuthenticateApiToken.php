<?php

namespace App\Http\Middleware;

use App\Http\Api\ApiError;
use App\Http\CurrentApiToken;
use App\Services\ApiTokens;
use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /api/v1 įleidžia tik su galiojančiu tokenu antraštėje „Authorization: Bearer“; slapukai čia neveikia.
 * Klaidų tekstų kalba – pagal Accept-Language (įskiepio nustatymas, L14).
 */
final class AuthenticateApiToken
{
    public function __construct(private readonly ApiTokens $tokens) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return Locales::within($request, function (Request $request) use ($next): Response {
            $token = $this->tokens->authenticate($request->bearerToken());

            if ($token === null) {
                return ApiError::json('unauthorized', 401);
            }

            $request->attributes->set(CurrentApiToken::ATTRIBUTE, $token);

            return $next($request);
        });
    }
}
