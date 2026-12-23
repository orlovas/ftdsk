<?php

namespace App\Http;

use App\Models\DeviceSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie as CookieFacade;
use Symfony\Component\HttpFoundation\Cookie;

final class DeviceCookie
{
    /** Atsijungus naršyklė ištrina ir tai, ką šis adresas joje laikė (localStorage ir kt.). Slapukų neliečia. */
    public const CLEAR_STORAGE = ['Clear-Site-Data' => '"storage"'];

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
     * Galiojantis įrenginys, kurio slapukas atėjo su užklausa (null – slapuko nėra arba įrenginys nebegalioja).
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
