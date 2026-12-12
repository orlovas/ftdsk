<?php

namespace App\Services;

use App\Enums\LoggedAction;
use App\Enums\ReportStatus;
use App\Jobs\SendAlbumBlockedNotice;
use App\Jobs\SendReportDecision;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Album;
use App\Models\ContentReport;
use App\Zip\ZipPartTransitions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Operatoriaus blokavimas (D-272, D-305) – vienintelė vieta, kuri keičia albums.blocked_* ir pranešimo sprendimą
 * (content_reports.status, decided_*). Galerija svečiams tampa neprieinama (GalleryController), ZIP dalys atšaukiamos ir
 * nebestatomos (Album::published()), niekas netrinama. Fotografas gauna motyvus (DSA 17 str.), pranešėjas – sprendimą.
 *
 * Viskas vienoje transakcijoje su albumo eilutės užraktu: du operatoriai (ar dvi kortelės) neužblokuos dukart ir neišsiųs
 * dviejų laiškų. Laiškai statomi į eilę tik po COMMIT; eilėje – tik id.
 *
 * Pranešimo būseną be šio failo keičia tik ReportController::store() (naujas): abu – ArchitectureTest::OTHER_STATUS_OWNERS (Q-097).
 */
final class AlbumBlocker
{
    public function __construct(
        private readonly ActionLog $log,
        private readonly ZipPartTransitions $zipParts,
    ) {}

    /**
     * @return bool ar užblokuota dabar (false – jau buvo užblokuota, nieko nekeista)
     */
    /**
     * @param  string  $facts  faktai ir aplinkybės (DSA 17 str. 3 d. b p.)
     * @param  string  $basis  pagrindas: neteisėtas turinys pagal … ar sąlygų punktas (17 str. 3 d. d–e p.)
     */
    public function block(Request $request, Admin $admin, Album $album, string $facts, string $basis, ?ContentReport $report): bool
    {
        // Laukas vienas (D-305): fotografas laiške ir kabinete mato abu, pranešėjas – tik pagrindą (šablonas B „trumpai“).
        $reason = (string) __('ftdsk.blocked.reason', ['facts' => $facts, 'basis' => $basis]);

        return DB::transaction(function () use ($request, $admin, $album, $reason, $basis, $report): bool {
            $locked = Album::query()->lockForUpdate()->findOrFail($album->id);

            if ($locked->blocked_at !== null) {
                return false;
            }

            $now = Carbon::now();
            $locked->forceFill([
                'blocked_at' => $now,
                'blocked_reason' => $reason,
                'blocked_report_id' => $report?->id,
            ])->save();

            // Epocha +1 ir visos dalys „deleted“ (kaip išsaugojus slaptažodį, D-129): jau išduotos nuorodos nebetinka.
            $this->zipParts->revoke($locked);

            if ($report !== null) {
                $this->decide($report, ReportStatus::Actioned, $admin, $basis, $now);
            }

            $this->log->admin($request, $admin, LoggedAction::AlbumBlocked, $locked, $report === null ? [] : ['report_id' => $report->id]);

            SendAlbumBlockedNotice::dispatch($locked->id)->afterCommit();

            if ($report?->reporter_email !== null) {
                SendReportDecision::dispatch($report->id)->afterCommit();
            }

            return true;
        });
    }

    /**
     * Nuėmimas: laukai į null, ZIP dalis vėl sudarys ftdsk:reconcile-zips (nauja epocha). Pranešimo sprendimas nekeičiamas –
     * istorija žurnale. Laiškų nėra: D-272 jų nereikalauja.
     *
     * @return bool ar nuimta dabar (false – nebuvo užblokuota)
     */
    public function unblock(Request $request, Admin $admin, Album $album): bool
    {
        return DB::transaction(function () use ($request, $admin, $album): bool {
            // Ta pati eilių tvarka kaip visur: pirma paskyra, paskui albumas.
            $account = Account::query()->whereIn('id', Album::query()->select('account_id')->whereKey($album->id))->lockForUpdate()->firstOrFail();
            $locked = Album::query()->lockForUpdate()->findOrFail($album->id);

            if ($locked->blocked_at === null) {
                return false;
            }

            $reportId = $locked->blocked_report_id;
            $locked->forceFill(['blocked_at' => null, 'blocked_reason' => null, 'blocked_report_id' => null])->save();

            // Kol galerija buvo užblokuota, apie jos RAW laiškų nebuvo (D-354): diena atsargos virš ilgiausio įspėjimo.
            if ($locked->rawFiles()->whereNull('deleted_at')->exists()) {
                $account->postponeRawErasure((int) max([0, ...(array) config('ftdsk.raw.erase_notice_days')]) + 1);
            }

            $this->log->admin($request, $admin, LoggedAction::AlbumUnblocked, $locked, $reportId === null ? [] : ['report_id' => $reportId]);

            return true;
        });
    }

    private function decide(ContentReport $report, ReportStatus $status, Admin $admin, string $note, Carbon $at): void
    {
        $report->status = $status;
        $report->decided_at = $at;
        $report->decided_by_admin_id = $admin->id;
        $report->decision_note = $note;
        $report->save();
    }
}
