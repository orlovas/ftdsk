<?php

namespace App\Http\Controllers;

use App\Http\DeviceCookie;
use App\Models\LoginToken;
use App\Services\LoginLinkActivator;
use App\Support\InAppBrowser;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prisijungimas naujame įrenginyje nuoroda iš laiško (D-073).
 */
class LoginController extends Controller
{
    /**
     * Vien atidarius nuorodą įrenginys neprijungiamas: nuorodas patys atidaro pašto skeneriai (kaip D-072).
     */
    public function show(Request $request, LoginLinkActivator $activator, string $token): Response
    {
        $link = LoginToken::findByToken($token);

        if ($link === null) {
            return $this->unusable('not_found', 404);
        }

        if (DeviceCookie::device($request)?->account_id === $link->account_id) {
            return redirect()->route('app.albums');
        }

        if (! $link->isUsable()) {
            return $this->unusable('expired', 410);
        }

        if (InAppBrowser::matches($request->userAgent())) {
            return response()->view('invite.in_app_browser');
        }

        return response()->view('login.show', [
            'token' => $token,
            'email' => $link->account->email,
            'replaced' => $activator->devicesToReplace($link->account),
        ]);
    }

    public function activate(Request $request, LoginLinkActivator $activator, string $token): Response
    {
        $link = LoginToken::findByToken($token);

        if ($link === null) {
            return $this->unusable('not_found', 404);
        }

        if (DeviceCookie::device($request)?->account_id === $link->account_id) {
            return redirect()->route('app.albums');
        }

        if (InAppBrowser::matches($request->userAgent())) {
            return response()->view('invite.in_app_browser', [], 403);
        }

        // Šioje naršyklėje buvęs kitos paskyros įrenginys: jo slapukas bus perrašytas, todėl sesija atšaukiama,
        // kad neliktų neprieinama ir neužimtų vietos anos paskyros įrenginių riboje.
        $previous = DeviceCookie::device($request);

        $deviceToken = $activator->activate($link, $request->userAgent());

        if ($deviceToken === null) {
            return $this->unusable('expired', 410);
        }

        $previous?->revoke();

        return redirect()
            ->route('app.albums')
            ->withCookie(DeviceCookie::make($deviceToken));
    }

    private function unusable(string $reason, int $status): Response
    {
        return response()->view('login.unusable', ['reason' => $reason], $status);
    }
}
