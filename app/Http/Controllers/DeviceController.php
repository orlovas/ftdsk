<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Http\DeviceCookie;
use App\Models\DeviceSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public function index(Request $request): View
    {
        $current = CurrentDevice::of($request);

        $devices = $current->account
            ->deviceSessions()
            ->whereNull('revoked_at')
            ->orderByDesc('last_seen_at')
            ->get();

        return view('app.devices', [
            'devices' => $devices,
            'currentId' => $current->id,
        ]);
    }

    public function revoke(Request $request, DeviceSession $device): RedirectResponse
    {
        $current = CurrentDevice::of($request);

        abort_unless($device->account_id === $current->account_id, 404);

        if ($device->is($current)) {
            // Atšaukiamas tas pats objektas, kurį mato AuthenticateDevice,
            // kad ši nepratęstų ką tik atšaukto slapuko.
            $current->revoke();

            return redirect()->route('home')->withCookie(DeviceCookie::forget());
        }

        $device->revoke();

        return redirect()->route('app.devices');
    }
}
