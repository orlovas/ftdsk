<?php

namespace App\Http\Controllers;

use App\Http\Middleware\AuthenticateAdmin;
use App\Models\Account;
use App\Models\Admin;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administratoriaus prisijungimas (ADR-B17, D-202). Kol nėra A2 – tik slaptažodis; TOTP laukas ateis su A2.
 * Bet koks atsisakymas (neteisingi duomenys, išjungtas, per daug bandymų, užrakinta) duoda tą pačią klaidą:
 * iš atsakymo nesužinosi, ar toks administratorius yra.
 */
class AdminLoginController extends Controller
{
    public function create(): View
    {
        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $email = Account::normalizeEmail($request->input('email'));
        $password = $request->input('password');
        $ipKey = 'admin-login:ip:'.$request->ip();
        $emailKey = 'admin-login:email:'.hash('sha256', $email);

        $refused = RateLimiter::tooManyAttempts($ipKey, (int) config('ftdsk.admin.login_attempts_per_minute'))
            || RateLimiter::tooManyAttempts($emailKey, (int) config('ftdsk.admin.lockout_after_failures'));

        RateLimiter::hit($ipKey, 60);

        if ($refused || ! is_string($password) || $email === '' || ! $this->attempt($email, $password)) {
            if (! $refused) {
                RateLimiter::hit($emailKey, 60 * (int) config('ftdsk.admin.lockout_minutes'));
            }

            throw ValidationException::withMessages(['email' => __('admin.login.failed')]);
        }

        RateLimiter::clear($emailKey);
        $request->session()->regenerate();
        AuthenticateAdmin::startSession($request);

        /** @var Admin $admin */
        $admin = Auth::guard('admin')->user();
        $admin->last_login_at = now();
        $admin->save();

        return redirect()->route('admin.home');
    }

    public function destroy(Request $request): RedirectResponse
    {
        AuthenticateAdmin::end($request);

        return redirect()->route('admin.login');
    }

    private function attempt(string $email, string $password): bool
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('admin');

        return $guard->attemptWhen(
            ['email' => $email, 'password' => $password],
            fn (Admin $admin): bool => $admin->disabled_at === null,
        );
    }
}
