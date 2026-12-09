<?php

namespace App\Http\Controllers;

use App\Http\DeviceCookie;
use App\Jobs\SendLoginLink;
use App\Models\Account;
use App\Models\LoginToken;
use App\Services\GalleryAccess;
use App\Services\LoginLinkActivator;
use App\Support\InAppBrowser;
use App\Support\LimitWait;
use App\Support\Limits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prisijungimas naujame įrenginyje nuoroda iš laiško (D-073).
 */
class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        if (DeviceCookie::device($request) !== null) {
            return redirect()->route('app.albums');
        }

        $sent = $request->session()->get('login_sent');

        if (is_string($sent)) {
            return response()->view('login.sent', [
                'email' => $sent,
                'minutes' => (int) config('ftdsk.login.link_ttl_minutes'),
            ]);
        }

        return response()->view('login.create');
    }

    /**
     * Atsakymas tas pats, ar paskyra su tokiu adresu yra, ar ne, ir ar adreso laiškų riba pasiekta.
     */
    public function send(Request $request, GalleryAccess $networks): RedirectResponse
    {
        $decay = 60 * (int) config('ftdsk.login.decay_minutes');
        $network = $networks->loginNetwork($request);
        $ipLimit = 'login-ip:'.$network;

        if (RateLimiter::tooManyAttempts($ipLimit, (int) config('ftdsk.login.max_requests_per_ip'))) {
            throw ValidationException::withMessages(['email' => __('ftdsk.gallery.locked.too_many', [
                'minutes' => LimitWait::minutes($ipLimit),
            ])]);
        }

        RateLimiter::hit($ipLimit, $decay);

        $request->merge(['email' => Account::normalizeEmail($request->input('email'))]);
        $message = __('ftdsk.email.invalid');
        $email = (string) $request->validate(
            ['email' => ['required', 'email:rfc', 'max:255']],
            ['email.required' => $message, 'email.email' => $message, 'email.max' => $message],
        )['email'];

        // Laiškų riba – adresui iš to paties tinklo ir adresui per parą. Pirmoji neleidžia vienam tinklui užversti
        // pašto ir kartu neužrakina savininko, kuris prašo iš savo tinklo; antroji – lubos, kurių neperžengia ir daug tinklų.
        $perNetwork = 'login-email:'.hash('sha256', $email.'|'.$network);
        $perDay = 'login-email-day:'.hash('sha256', $email);

        if (! RateLimiter::tooManyAttempts($perNetwork, (int) config('ftdsk.login.max_letters_per_email_and_network'))
            && ! RateLimiter::tooManyAttempts($perDay, (int) config('ftdsk.login.max_letters_per_email_per_day'))) {
            RateLimiter::hit($perNetwork, $decay);
            RateLimiter::hit($perDay, 24 * 60 * 60);
            SendLoginLink::dispatch($email);
        }

        return redirect()->route('login')->with('login_sent', $email);
    }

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
            'maxDevices' => Limits::for($link->account)->maxDevices(),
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
