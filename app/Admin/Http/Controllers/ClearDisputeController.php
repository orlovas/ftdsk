<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Models\Account;
use App\Models\Admin;
use App\Services\ActionLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * D-495: operatorius nuima ginčo žymą (`accounts.payment_disputed_at`), kad paskyra vėl galėtų pirkti ftdsk+.
 * Owner, šviežias kodas (AuthorizeAdminAction). Istorija – `action_log` (`dispute_cleared`, be meta).
 */
final class ClearDisputeController
{
    public function __invoke(Request $request, ActionLog $log, AdminActionAlerts $alerts, string $id): RedirectResponse
    {
        $admin = Admin::signedIn($request);

        $cleared = DB::transaction(function () use ($id, $log, $request, $admin): ?Account {
            $account = Account::query()->lockForUpdate()->findOrFail($id);

            if ($account->payment_disputed_at === null) {
                return null;
            }

            $account->payment_disputed_at = null;
            $account->save();
            $log->admin($request, $admin, LoggedAction::DisputeCleared, $account);

            return $account;
        });

        $back = redirect()->route('admin.accounts.show', ['id' => $id]);

        if ($cleared === null) {
            return $back->withErrors(['dispute' => (string) __('admin.dispute.unchanged')]);
        }

        defer(fn () => $alerts->performed($admin, AdminAction::ClearDispute, $cleared));

        return $back->with('admin_dispute_cleared', true);
    }
}
