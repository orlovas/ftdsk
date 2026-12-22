<?php

namespace App\Http\Middleware;

use App\Http\CurrentDevice;
use App\Http\DeviceCookie;
use App\Models\DeviceSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Įleidžia tik su galiojančiu įrenginio slapuku (DeviceCookie): be jo – 401 su puslapiu ir nuoroda į prisijungimą. Rastas įrenginys
 * atnaujinamas (last_seen_at), padedamas į užklausą (CurrentDevice) ir slapukas pratęsiamas, nebent įrenginys ką tik atšauktas.
 * Albumo savininkystę tikrina EnsureAlbumOwner, ne čia.
 */
class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $device = DeviceCookie::device($request);

        if ($device === null) {
            return $this->deny();
        }

        $this->touch($device);

        $request->attributes->set(CurrentDevice::ATTRIBUTE, $device);

        /** @var Response $response */
        $response = $next($request);

        // Slapukas pratęsiamas kiekvieno apsilankymo metu, nebent įrenginys ką tik atšauktas.
        if ($device->revoked_at === null) {
            $token = $request->cookie(DeviceCookie::name());

            $response->headers->setCookie(DeviceCookie::make(is_string($token) ? $token : ''));
        }

        // Kabineto atsakymai pagal nutylėjimą nekešuojami, nebent atsakyme jau nustatytas viešas podėlis, max-age arba s-maxage.
        if (! $this->allowsCaching($response)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function allowsCaching(Response $response): bool
    {
        return $response->headers->hasCacheControlDirective('public')
            || $response->headers->hasCacheControlDirective('max-age')
            || $response->headers->hasCacheControlDirective('s-maxage');
    }

    private function deny(): Response
    {
        return response()
            ->view('auth.required', [], 401)
            ->header('Cache-Control', 'no-store, private')
            ->withCookie(DeviceCookie::forget());
    }

    private function touch(DeviceSession $device): void
    {
        $threshold = Carbon::now()->subMinutes((int) config('ftdsk.device.touch_after_minutes'));

        if ($device->last_seen_at === null || $device->last_seen_at->lt($threshold)) {
            $device->last_seen_at = Carbon::now();
            $device->save();
        }
    }
}
