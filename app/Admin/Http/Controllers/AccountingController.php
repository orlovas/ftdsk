<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Exceptions\PaymentGatewayFailed;
use App\Models\Admin;
use App\Services\ActionLog;
use App\Services\Billing\AccountingCsv;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

use function Illuminate\Support\defer;

/**
 * Mėnesio CSV buhalterijai (D-477, D-490). Failas – POST, tik owner ir su šviežiu kodu (AuthorizeAdminAction): jame visų to
 * mėnesio pirkėjų rekvizitai. Serveryje failas nelaikomas.
 */
final class AccountingController
{
    public function show(Request $request): View
    {
        $now = now((string) config('ftdsk.display_timezone'));

        return view('admin.accounting', [
            'canExport' => AdminAction::ExportAccounting->allows(Admin::signedIn($request)->role),
            'month' => $now->copy()->subMonthNoOverflow()->format('Y-m'),
            'first' => (string) config('ftdsk.billing.first_month'),
            'last' => $now->format('Y-m'),
        ]);
    }

    public function export(Request $request, AccountingCsv $csv, ActionLog $log, AdminActionAlerts $alerts): Response|RedirectResponse
    {
        $admin = Admin::signedIn($request);
        $month = $request->input('month');
        $back = redirect()->route('admin.accounting')->withInput(is_string($month) ? ['month' => $month] : []);

        $current = now((string) config('ftdsk.display_timezone'))->format('Y-m');

        if (! is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1
            || $month < (string) config('ftdsk.billing.first_month') || $month > $current) {
            return $back->withErrors(['month' => (string) __('admin.accounting.bad_month')]);
        }

        try {
            $body = $csv->build($month);
        } catch (PaymentGatewayFailed $e) {
            report($e);

            return $back->withErrors(['month' => (string) __('admin.accounting.stripe_failed')]);
        }

        $log->admin($request, $admin, LoggedAction::AccountingExported, $admin, ['month' => $month]);
        defer(fn () => $alerts->performed($admin, AdminAction::ExportAccounting, $admin));

        return response($body, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename=ftdsk-'.$month.($month === $current ? '-nepilnas' : '').'.csv',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
