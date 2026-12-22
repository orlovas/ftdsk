<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Enums\ExportReason;
use App\Enums\LoggedAction;
use App\Exceptions\ExportRefused;
use App\Models\Account;
use App\Models\Admin;
use App\Services\AccountExports;
use App\Services\ActionLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

use function Illuminate\Support\defer;

/**
 * D-452: operatorius pradeda visų albumų eksportą, kai uždaroma paslauga ar nutraukiama sutartis (ToS 4.4, 7.7, 8).
 * Owner, šviežias kodas (AuthorizeAdminAction). Failų operatorius negauna: juos kabinete mato tik fotografas.
 */
final class RequestExportController
{
    public function __invoke(Request $request, AccountExports $exports, ActionLog $log, AdminActionAlerts $alerts, string $id): RedirectResponse
    {
        $admin = Admin::signedIn($request);
        $back = redirect()->route('admin.accounts.show', ['id' => $id]);
        $reason = ExportReason::from($request->validate([
            'reason' => ['required', Rule::enum(ExportReason::class)->only(ExportReason::byOperator())],
        ], ['reason.*' => (string) __('admin.export.bad_reason')])['reason']);

        try {
            $account = DB::transaction(function () use ($id, $exports, $log, $request, $admin, $reason): ?Account {
                $account = Account::query()->lockForUpdate()->findOrFail($id);

                // Be adreso ar el. pašto albumai neskelbiami (AlbumPublisher), jų ZIP nebūtų, ir eksportas lauktų amžinai.
                if ($account->slug === null || $account->email === null) {
                    return null;
                }

                $exports->request($account, $reason);
                $log->admin($request, $admin, LoggedAction::ExportRequested, $account);

                return $account;
            });
        } catch (ExportRefused) {
            return $back->withErrors(['export' => (string) __('admin.export.pending')]);
        }

        if ($account === null) {
            return $back->withErrors(['export' => (string) __('admin.export.needs_email')]);
        }

        defer(fn () => $alerts->performed($admin, AdminAction::RequestExport, $account));

        return $back->with('admin_export_requested', true);
    }
}
