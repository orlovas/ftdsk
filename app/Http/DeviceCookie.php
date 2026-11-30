<?php

namespace App\Http;

use App\Models\DeviceSession;
use Illuminate\Http\Request;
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

    /**
     * Neatšauktas įrenginys, kurio slapukas atėjo su užklausa (null – slapuko nėra arba įrenginys atšauktas).
     */
    public static function device(Request $request): ?DeviceSession
    {
        $token = $request->cookie(self::name());

        return is_string($token) && $token !== '' ? DeviceSession::findActiveByToken($token) : null;
    }

    public static function forget(): Cookie
    {
        return CookieFacade::forget(self::name());
    }
}
