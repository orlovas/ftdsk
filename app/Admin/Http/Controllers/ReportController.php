<?php

namespace App\Admin\Http\Controllers;

use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Models\Admin;
use App\Models\Album;
use App\Models\ContentReport;
use App\Services\ActionLog;
use App\Support\DisplayTime;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Vieno pranešimo apie turinį kortelė (D-273). Tik skaito: visi laukai, kuriuos pateikė pranešėjas, ir sprendimas.
 * Kortelėje yra pranešėjo asmens duomenys, todėl atidarymas įrašomas į žurnalą (D-205), kaip paskyros peržiūra.
 */
final class ReportController
{
    public function __invoke(Request $request, ActionLog $log, string $id): View
    {
        $report = ContentReport::query()->findOrFail($id);

        $log->viewed($request, LoggedAction::ViewReport, $report);

        $none = (string) __('admin.table.none');
        $role = Admin::signedIn($request)->role;
        // Blokavimo formai (R2): tik albumo id ir blokavimo laukai.
        $album = $report->album_id === null ? null
            : Album::query()->select(['id', 'blocked_at', 'blocked_reason', 'blocked_report_id'])->find($report->album_id);

        return view('admin.report', [
            'report' => $report,
            'album' => $album,
            'canBlock' => AdminAction::BlockAlbum->allows($role),
            'canUnblock' => AdminAction::UnblockAlbum->allows($role),
            'fields' => [
                __('admin.reports.field.received') => DisplayTime::format($report->created_at) ?? $none,
                __('admin.reports.field.category') => $report->category->value.($report->category->isUrgent() ? ' · '.__('admin.reports.urgent') : ''),
                __('admin.reports.field.status') => $report->status->value,
                __('admin.reports.field.url') => $report->url,
                __('admin.reports.field.album') => $report->album_id ?? $none,
                __('admin.reports.field.photo') => $report->photo_id ?? $none,
                __('admin.reports.field.name') => $report->reporter_name ?? $none,
                __('admin.reports.field.email') => $report->reporter_email ?? $none,
                __('admin.reports.field.good_faith') => DisplayTime::format($report->good_faith_at) ?? $none,
                __('admin.reports.field.decided') => DisplayTime::format($report->decided_at) ?? $none,
                __('admin.reports.field.decided_by') => $report->decided_by_admin_id ?? $none,
            ],
        ]);
    }
}
