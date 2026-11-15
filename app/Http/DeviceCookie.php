<?php

namespace App\Http;

use Illuminate\Support\Facades\Cookie as CookieFacade;
use Symfony\Component\HttpFoundation\Cookie;

final class DeviceCookie
{
    public static function name(): string
    {
        return (string) config('ftdsk.device.cookie');
    }

    public static function make(string $token): Cookie
    {
        return CookieFacade::make(
            self::name(),
            $token,
            (int) config('ftdsk.device.lifetime_minutes'),
        );
    }

    public static function forget(): Cookie
    {
        return CookieFacade::forget(self::name());
    }
}
