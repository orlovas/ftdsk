<?php

namespace App\Http\Middleware;

use App\Alerts\AdminLoginAlerts;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Models\Admin;
use App\Services\ActionLog;
use App\Services\AdminTotp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

use function Illuminate\Support\defer;

/**
 * Administratoriaus rašymo veiksmo vartai (ADR-B17, D-203, D-204): vaidmens teisė ir šviežias TOTP kodas (step-up).
 * Kabinamas ant veiksmo maršruto su parametru: ->middleware(AuthorizeAdminAction::for(AdminAction::...)). Maršrutas
 * turi būti /admin grupėje (po AuthenticateAdmin) – tai tikrina AdminActionRoutesTest.
 *
 * Tvarka svarbi:
 * 1. Vaidmuo – pirmas: support ant owner veiksmo gauna 403, kodas nesunaudojamas ir neskaičiuojamas.
 * 2. Riba – prieš kodą: viršijus ribą kodas net netikrinamas (kitaip perrinkimas tęstųsi), atsakymas tas pats.
 *    Kaip prisijungime: ribos atmesti bandymai – be veiksmų žurnalo eilutės ir be perspėjimo (tik programos žurnale).
 * 3. Kodas – tik per AdminTotp::consume(): žingsnis turi būti naujesnis už paskutinį priimtą, todėl netinka nei
 *    jau panaudotas veiksmui, nei panaudotas prisijungiant.
 * Neteisingas, tuščias kodas ir viršyta riba duoda vieną klaidą; veiksmas neatliekamas.
 *
 * Teisė tikrinama AdminAction::allows() su administratoriumi iš guard „admin“, ne per Gate/can: – guard „admin“ nėra
 * numatytasis, o Gate be forUser() imtų $request->user() (numatytojo guard vartotoją).
 */
final class AuthorizeAdminAction
{
    public function __construct(
        private readonly AdminTotp $totp,
        private readonly ActionLog $log,
        private readonly AdminLoginAlerts $alerts,
    ) {}

    /**
     * Middleware eilutė maršrutui: vienintelis būdas užrašyti parametrą, kad AdminActionRoutesTest jį atpažintų.
     */
    public static function for(AdminAction $action): string
    {
        return self::class.':'.$action->value;
    }

    public function handle(Request $request, Closure $next, string $action): Response
    {
        // Nežinomas parametras – programuotojo klaida (ValueError), ne tyliai praleistas patikrinimas.
        $action = AdminAction::from($action);
        $admin = $request->user('admin');

        if (! $admin instanceof Admin) {
            // Be AuthenticateAdmin prieš šį middleware maršrutas būtų neapsaugotas: kristi, ne įleisti.
            throw new LogicException('AuthorizeAdminAction runs only after AuthenticateAdmin.');
        }

        if (! $action->allows($admin->role)) {
            Log::warning('access.admin_role_refused', ['admin' => $admin->getKey(), 'action' => $action->value]);
            abort(403);
        }

        if ($action->needsStepUp()) {
            $this->stepUp($request, $admin, $action);
        }

        return $next($request);
    }

    private function stepUp(Request $request, Admin $admin, AdminAction $action): void
    {
        $key = 'admin-step-up:'.$admin->getKey();
        $limit = (int) config('ftdsk.admin.step_up_failures');
        $failures = RateLimiter::hit($key, 60 * (int) config('ftdsk.admin.step_up_lockout_minutes'));

        if ($failures > $limit) {
            $this->refuse($admin, $action);
        }

        if ($this->totp->consume($admin, AdminTotp::codeFrom($request->input('code')))) {
            RateLimiter::clear($key);

            return;
        }

        // Taikinio (paskyros, kvietimo) middleware nežino; žurnale – kurio veiksmo kodas netiko.
        $meta = ['action' => $action->value];

        if ($failures >= $limit) {
            $meta['locked'] = true;
        }

        $this->log->admin($request, $admin, LoggedAction::StepUpFailed, null, $meta);
        defer(fn () => $this->alerts->stepUpFailed(), always: true);

        $this->refuse($admin, $action);
    }

    private function refuse(Admin $admin, AdminAction $action): never
    {
        Log::warning('access.admin_code_refused', ['admin' => $admin->getKey(), 'action' => $action->value]);

        throw ValidationException::withMessages(['code' => __('admin.step_up.failed')]);
    }
}
