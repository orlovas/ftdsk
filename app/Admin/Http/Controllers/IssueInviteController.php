<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Models\Admin;
use App\Services\ActionLog;
use App\Services\InviteIssuer;
use App\Support\DisplayTime;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use LogicException;

use function Illuminate\Support\defer;

/**
 * W3: kvietimo išdavimas iš administravimo (ADR-B17, D-209) – kaip komanda ftdsk:invite: tarifas, galiojimas, adreso dalis,
 * per InviteIssuer::issue(). Teisę (tik owner) ir šviežią kodą tikrina AuthorizeAdminAction ant POST maršruto; forma
 * support administratoriui neatidaroma, kad jis nevestų kodo veltui.
 *
 * Nuoroda parodoma vieną kartą: store() grąžina puslapį tiesiai, be nukreipimo, todėl žetonas nepatenka nei į sesiją,
 * nei į žurnalą, nei į perspėjimą. Atnaujinus puslapį forma siunčiama iš naujo ir jau panaudotas kodas atmetamas.
 */
final class IssueInviteController
{
    public function create(Request $request): View
    {
        abort_unless(AdminAction::IssueInvite->allows($this->admin($request)->role), 403);

        return view('admin.invite-form', [
            'plans' => array_map(fn (Plan $plan): string => $plan->value, Plan::cases()),
            'defaultDays' => (int) config('ftdsk.invite.valid_days'),
            'maxDays' => (int) config('ftdsk.admin.invite_max_days'),
        ]);
    }

    public function store(Request $request, InviteIssuer $issuer, ActionLog $log, AdminActionAlerts $alerts): View
    {
        $admin = $this->admin($request);
        $input = $request->validate([
            'plan' => ['required', Rule::enum(Plan::class)],
            'days' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('ftdsk.admin.invite_max_days')],
            'slug' => ['nullable', 'string'],
        ]);

        $plan = Plan::from($input['plan']);
        // Tuščias laukas – numatytasis galiojimas, kaip komandoje be --days; žurnalui reikia tikro skaičiaus.
        $days = isset($input['days']) ? (int) $input['days'] : (int) config('ftdsk.invite.valid_days');
        $slug = isset($input['slug']) ? (string) $input['slug'] : null;

        // Kvietimas ir jo žurnalo eilutė – kartu arba nieko: veiksmas be eilutės žurnale neturi likti.
        // Netinkama ar užimta adreso dalis meta ValidationException iš issue() – transakcija atšaukiama, forma grįžta su klaida.
        $issued = DB::transaction(function () use ($issuer, $log, $request, $admin, $plan, $days, $slug): array {
            $issued = $issuer->issue($plan, $days, $slug);
            $log->admin($request, $admin, LoggedAction::InviteIssued, $issued['invite'], ['plan' => $plan->value, 'valid_days' => $days]);

            return $issued;
        });

        $invite = $issued['invite'];
        defer(fn () => $alerts->performed($admin, AdminAction::IssueInvite, $invite));

        return view('admin.invite-issued', [
            'link' => route('invite.show', ['token' => $issued['token']]),
            'plan' => $plan->value,
            'expires' => DisplayTime::format($invite->expires_at),
            'slug' => $slug,
        ]);
    }

    private function admin(Request $request): Admin
    {
        $admin = $request->user('admin');

        if (! $admin instanceof Admin) {
            throw new LogicException('Issuing an invite needs a signed-in admin.');
        }

        return $admin;
    }
}
