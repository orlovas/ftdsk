<?php

namespace App\Http\Controllers;

use App\Alerts\AdminLoginAlerts;
use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Http\Middleware\AuthenticateAdmin;
use App\Models\Account;
use App\Models\Admin;
use App\Services\ActionLog;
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
use Throwable;

use function Illuminate\Support\defer;

/**
 * Administratoriaus prisijungimas (ADR-B17, D-202): slaptažodis ir TOTP kodas vienoje formoje.
 * Bet koks atsisakymas (neteisingi duomenys, išjungtas, per daug bandymų, užrakinta) duoda tą pačią klaidą:
 * iš atsakymo nesužinosi, ar toks administratorius yra.
 * Prisijungimas, nepavykęs bandymas ir atsijungimas rašomi į action_log; perspėjama apie kiekvieną prisijungimą ir nesėkmių seriją (D-205, D-206).
 * Bandymai, atmesti dėl ribų, slaptažodžio netikrina: nei žurnalo eilutės, nei perspėjimo (antplūdis neturi nei prirašyti
 * lentelės, nei kiekvienai užklausai laukti Telegram).
 * Perspėjimai siunčiami po atsakymo (defer, php-fpm jau atidavė puslapį): Telegram gali atsakyti iki
 * alerts.telegram.timeout_seconds, ir to administratorius neturi laukti.
 */
class AdminLoginController extends Controller
{
    public function create(): View
    {
        return view('admin.login');
    }

    public function store(Request $request, GalleryAccess $networks, AdminTotp $totp, ActionLog $log, AdminLoginAlerts $alerts): RedirectResponse
    {
        $email = Account::normalizeEmail($request->input('email'));
        $password = $request->input('password');
        $code = AdminTotp::codeFrom($request->input('code'));
        // Kaip LoginController: IPv6 skaičiuojamas pagal tinklą, kad ribos neapeitum keisdamas adresą savo /64.
        $ipKey = 'admin-login:ip:'.$networks->loginNetwork($request);
        // Nesėkmės ir užraktas – porai „tinklas + el. paštas“: bandymai iš vieno tinklo neužrakina prisijungimo iš kito.
        $pairKey = hash('sha256', $networks->network((string) $request->ip()).'|'.$email);
        $failuresKey = 'admin-login:failures:'.$pairKey;
        $lockKey = 'admin-login:locked:'.$pairKey;

        $ipAttempts = RateLimiter::hit($ipKey, 60);
        $lockoutAfter = (int) config('ftdsk.admin.lockout_after_failures');
        $lockoutSeconds = 60 * (int) config('ftdsk.admin.lockout_minutes');

        $refused = $ipAttempts > (int) config('ftdsk.admin.login_attempts_per_minute')
            || Cache::has($lockKey);

        $pairAttempts = 0;

        if (! $refused) {
            $pairAttempts = RateLimiter::hit($failuresKey, $lockoutSeconds);

            if ($pairAttempts > $lockoutAfter) {
                Cache::put($lockKey, true, $lockoutSeconds);
                $refused = true;
            }
        }

        if ($refused || ! is_string($password) || $email === '' || ! $this->attempt($email, $password, $code, $totp)) {
            if (! $refused) {
                $locked = false;

                if ($pairAttempts >= $lockoutAfter) {
                    Cache::put($lockKey, true, $lockoutSeconds);
                    RateLimiter::clear($failuresKey);
                    $locked = true;
                }
                // Taikinys – administratorius, kurio el. paštas įvestas (jei toks yra); paties el. pašto žurnale nėra.
                /** @var SessionGuard $guard */
                $guard = Auth::guard('admin');
                $claimed = $guard->getLastAttempted();
                $log->record(ActorType::Admin, null, LoggedAction::LoginFailed, $claimed instanceof Admin ? $claimed : null, $locked ? ['locked' => true] : [], $request);
                defer(fn () => $alerts->failed(), always: true);
            }

            throw ValidationException::withMessages(['email' => __('admin.login.failed')]);
        }

        /** @var Admin $admin */
        $admin = Auth::guard('admin')->user();

        try {
            // Prisijungimas be žurnalo eilutės neturi likti atviras.
            $log->admin($request, $admin, LoggedAction::Login);
        } catch (Throwable $exception) {
            AuthenticateAdmin::end($request);

            throw $exception;
        }

        RateLimiter::clear($failuresKey);
        $request->session()->regenerate();
        AuthenticateAdmin::startSession($request);

        $admin->last_login_at = now();
        $admin->save();

        defer(fn () => $alerts->succeeded($admin), always: true);

        return redirect()->route('admin.home');
    }

    public function destroy(Request $request, ActionLog $log): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();

        if ($admin instanceof Admin) {
            $log->admin($request, $admin, LoggedAction::Logout);
        }

        AuthenticateAdmin::end($request);

        return redirect()->route('admin.login');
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
