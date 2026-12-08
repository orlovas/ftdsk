<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Jobs\SendEmailChangeLink;
use App\Models\Account;
use App\Models\Admin;
use App\Services\ActionLog;
use App\Support\AccountEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * W5a: prašymas pakeisti fotografo el. paštą (ADR-B17, D-208). Owner, šviežias kodas (AuthorizeAdminAction). Adresas
 * tikrinamas taip pat kaip fotografo pirmas adresas (AccountEmail): užimtas kitos paskyros – atsisakymas, nesakant kieno.
 * Laiškas su nuoroda – tik naujam adresui, žetonas kuriamas eilės užduotyje (SendEmailChangeLink → EmailChangeIssuer).
 * Pats el. paštas keičiamas tik paspaudus nuorodą (W5b).
 */
final class RequestEmailChangeController
{
    public function __invoke(Request $request, ActionLog $log, AdminActionAlerts $alerts, string $id): RedirectResponse
    {
        $admin = Admin::signedIn($request);
        $account = Account::query()->select(['id'])->findOrFail($id);

        $email = AccountEmail::validate($request->input('new_email'), 'new_email');

        // Eilutė žurnale ir užduotis eilėje – kartu (kaip W4). Naujas adresas į žurnalą nerašomas (WP-10).
        DB::transaction(function () use ($log, $request, $admin, $account, $email): void {
            $log->admin($request, $admin, LoggedAction::EmailChangeRequested, $account);
            SendEmailChangeLink::dispatch($account->id, $email);
        });

        defer(fn () => $alerts->performed($admin, AdminAction::ChangeEmail, $account));

        return redirect()->route('admin.accounts.show', ['id' => $account->id])->with('admin_email_change_sent', true);
    }
}
