<?php

namespace App\Http\Controllers;

use App\Http\Middleware\AuthenticateAdmin;
use App\Models\Account;
use App\Models\Admin;
use App\Services\AdminTotp;
use App\Services\GalleryAccess;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administratoriaus prisijungimas (ADR-B17, D-202): slaptažodis ir TOTP kodas vienoje formoje.
 * Bet koks atsisakymas (neteisingi duomenys, išjungtas, per daug bandymų, užrakinta) duoda tą pačią klaidą:
 * iš atsakymo nesužinosi, ar toks administratorius yra.
 */
class AdminLoginController extends Controller
{
    public function create(): View
    {
        return view('admin.login');
    }

    public function store(Request $request, GalleryAccess $networks, AdminTotp $totp): RedirectResponse
    {
        $email = Account::normalizeEmail($request->input('email'));
        $password = $request->input('password');
        $code = $request->input('code');
        $code = is_string($code) ? (string) preg_replace('/\s+/', '', $code) : '';
        // Kaip LoginController: IPv6 skaičiuojamas pagal tinklą, kad ribos neapeitum keisdamas adresą savo /64.
        $ipKey = 'admin-login:ip:'.$networks->network((string) $request->ip(), (int) config('ftdsk.login.ipv6_prefix'));
        $emailKey = hash('sha256', $email);
        $failuresKey = 'admin-login:failures:'.$emailKey;
        $lockKey = 'admin-login:locked:'.$emailKey;

        $refused = RateLimiter::tooManyAttempts($ipKey, (int) config('ftdsk.admin.login_attempts_per_minute'))
            || Cache::has($lockKey);

        RateLimiter::hit($ipKey, 60);

        if ($refused || ! is_string($password) || $email === '' || ! $this->attempt($email, $password, $code, $totp)) {
            if (! $refused) {
                $this->countFailure($failuresKey, $lockKey);
            }

            throw ValidationException::withMessages(['email' => __('admin.login.failed')]);
        }

        RateLimiter::clear($failuresKey);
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

    /**
     * Nesėkmės skaičiuojamos lange (lockout_minutes). Pasiekus ribą el. paštas užrakinamas lockout_minutes
     * nuo paskutinės nesėkmės, o skaitiklis pradedamas iš naujo.
     */
    private function countFailure(string $failuresKey, string $lockKey): void
    {
        $seconds = 60 * (int) config('ftdsk.admin.lockout_minutes');

        if (RateLimiter::hit($failuresKey, $seconds) >= (int) config('ftdsk.admin.lockout_after_failures')) {
            Cache::put($lockKey, true, $seconds);
            RateLimiter::clear($failuresKey);
        }
    }

    /**
     * Kodas tikrinamas tik po teisingo slaptažodžio ir tik neišjungtam: kitaip neteisingas slaptažodis
     * „sunaudotų“ teisėto administratoriaus kodą.
     */
    private function attempt(string $email, string $password, string $code, AdminTotp $totp): bool
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('admin');

        return $guard->attemptWhen(
            ['email' => $email, 'password' => $password],
            fn (Admin $admin): bool => $admin->disabled_at === null && $totp->consume($admin, $code),
        );
    }
}
