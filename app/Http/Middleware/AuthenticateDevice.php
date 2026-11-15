<?php

namespace App\Http\Middleware;

use App\Http\CurrentDevice;
use App\Http\DeviceCookie;
use App\Models\DeviceSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie(DeviceCookie::name());

        $device = is_string($token) && $token !== ''
            ? DeviceSession::findActiveByToken($token)
            : null;

        if ($device === null || ! is_string($token)) {
            return response()
                ->view('auth.required', [], 401)
                ->withCookie(DeviceCookie::forget());
        }

        $this->touch($device);

        $request->attributes->set(CurrentDevice::ATTRIBUTE, $device);

        /** @var Response $response */
        $response = $next($request);

        // Slapukas pratęsiamas kiekvieno apsilankymo metu, nebent įrenginys ką tik atšauktas.
        if ($device->revoked_at === null) {
            $response->headers->setCookie(DeviceCookie::make($token));
        }

        return $response;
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
