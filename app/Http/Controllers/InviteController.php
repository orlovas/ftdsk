<?php

namespace App\Http\Controllers;

use App\Enums\InviteStatus;
use App\Exceptions\InviteNotUsable;
use App\Http\DeviceCookie;
use App\Models\Invite;
use App\Services\InviteActivator;
use App\Support\InAppBrowser;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InviteController extends Controller
{
    /**
     * Pakvietimo puslapis. Vien atidarius nuorodą vieta neužimama (D-072):
     * nuorodas patys atidaro pašto skeneriai ir žinučių programėlės.
     */
    public function show(Request $request, string $token): Response
    {
        $invite = Invite::findByToken($token);

        if ($invite === null) {
            return $this->tokenPage($this->unusable('not_found', 404));
        }

        if ($this->activatedOnThisDevice($request, $invite)) {
            return redirect()->route('app.albums');
        }

        $status = $invite->status();

        if ($status !== InviteStatus::Active) {
            return $this->tokenPage($this->unusable($status->value, 410));
        }

        if (InAppBrowser::matches($request->userAgent())) {
            return $this->tokenPage(response()->view('invite.in_app_browser'));
        }

        return $this->tokenPage(response()->view('invite.show', [
            'token' => $token,
            'devicesLeft' => max(0, $invite->maxDevices() - $invite->devicesInUse()),
            'needsEmail' => $invite->needsEmail(),
        ]));
    }

    public function activate(Request $request, InviteActivator $activator, string $token): Response
    {
        $invite = Invite::findByToken($token);

        if ($invite === null) {
            return $this->unusable('not_found', 404);
        }

        if ($this->activatedOnThisDevice($request, $invite)) {
            return redirect()->route('app.albums');
        }

        if (InAppBrowser::matches($request->userAgent())) {
            return response()->view('invite.in_app_browser', [], 403);
        }

        // Kitos paskyros įrenginys šioje naršyklėje atšaukiamas, kaip ir prisijungiant nuoroda iš laiško.
        $previous = DeviceCookie::device($request);

        try {
            $deviceToken = $activator->activate($invite, $request->userAgent(), $request->input('email'));
        } catch (InviteNotUsable $e) {
            return $this->unusable($e->status->value, 410);
        }

        $previous?->revoke();

        return redirect()
            ->route('app.albums')
            ->withCookie(DeviceCookie::make($deviceToken));
    }

    private function activatedOnThisDevice(Request $request, Invite $invite): bool
    {
        // Bet kuris tos pačios paskyros įrenginys, ir prijungtas nuoroda iš laiško.
        $device = DeviceCookie::device($request);

        return $device !== null && $invite->account_id !== null && $device->account_id === $invite->account_id;
    }

    private function unusable(string $reason, int $status): Response
    {
        return response()->view('invite.unusable', ['reason' => $reason], $status);
    }

    private function tokenPage(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
