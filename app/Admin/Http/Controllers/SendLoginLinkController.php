<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Jobs\SendLoginLink;
use App\Models\Account;
use App\Models\Admin;
use App\Services\ActionLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use LogicException;

use function Illuminate\Support\defer;

/**
 * W4: prisijungimo nuoroda fotografui iš administravimo (ADR-B17, D-204). Tik į išsaugotą paskyros el. paštą –
 * administratorius adreso neįveda – ir tuo pačiu keliu kaip vieša forma: SendLoginLink → LoginLinkIssuer (žetonas
 * kuriamas eilės užduotyje, į žurnalą ir eilę nepatenka). Teisę (owner ir support) ir šviežią kodą tikrina
 * AuthorizeAdminAction ant maršruto.
 *
 * Riba – savo, vienai paskyrai (admin.login_links_*), ne viešos formos login.*: tos skaičiuoja tinklą ir adresą, o čia
 * siunčia vienas administratorius. Ribos atmestas bandymas – be žurnalo eilutės ir be laiško, kaip prisijungime.
 */
final class SendLoginLinkController
{
    public function __invoke(Request $request, ActionLog $log, AdminActionAlerts $alerts, string $id): RedirectResponse
    {
        $admin = $request->user('admin');

        if (! $admin instanceof Admin) {
            throw new LogicException('Sending a login link needs a signed-in admin.');
        }

        $account = Account::query()->select(['id', 'email'])->findOrFail($id);
        $email = $account->email;

        if ($email === null) {
            throw ValidationException::withMessages(['login_link' => __('admin.login_link.no_email')]);
        }

        $limit = 'admin-login-link:'.$account->id;

        if (RateLimiter::tooManyAttempts($limit, (int) config('ftdsk.admin.login_links_per_account'))) {
            throw ValidationException::withMessages(['login_link' => __('admin.login_link.too_many', [
                'minutes' => max(1, (int) ceil(RateLimiter::availableIn($limit) / 60)),
            ])]);
        }

        // Eilutė žurnale ir užduotis eilėje – kartu (eilė – duomenų bazėje, ta pati transakcija): laiškas be eilutės
        // žurnale neišeina.
        DB::transaction(function () use ($log, $request, $admin, $account, $email): void {
            $log->admin($request, $admin, LoggedAction::LoginLinkSent, $account);
            SendLoginLink::dispatch($email);
        });

        RateLimiter::hit($limit, 60 * (int) config('ftdsk.admin.login_links_decay_minutes'));
        defer(fn () => $alerts->performed($admin, AdminAction::SendLoginLink, $account));

        return redirect()->route('admin.accounts.show', ['id' => $account->id])->with('admin_login_link_sent', true);
    }
}
