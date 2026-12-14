<?php

namespace App\Http;

use App\Models\ApiToken;
use Illuminate\Http\Request;
use LogicException;

/**
 * Tokenas, kurį į užklausą įdeda AuthenticateApiToken.
 */
final class CurrentApiToken
{
    public const ATTRIBUTE = 'ftdsk.api_token';

    public static function of(Request $request): ApiToken
    {
        $token = $request->attributes->get(self::ATTRIBUTE);

        if (! $token instanceof ApiToken) {
            throw new LogicException('Route is not protected by AuthenticateApiToken.');
        }

        return $token;
    }
}
