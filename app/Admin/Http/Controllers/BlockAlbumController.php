<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Enums\ReportStatus;
use App\Models\Admin;
use App\Models\Album;
use App\Models\ContentReport;
use App\Services\AlbumBlocker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

/**
 * R2: operatorius užblokuoja galeriją (D-272). Iš pranešimo kortelės (report_id – to paties albumo pranešimas) arba iš
 * albumo kortelės (be pranešimo). Priežastis privaloma: ji eina fotografui (DSA 17 str.) ir pranešėjui. Teisę (owner) ir
 * šviežią kodą tikrina AuthorizeAdminAction; visa kita – AlbumBlocker.
 */
final class BlockAlbumController
{
    public function __invoke(Request $request, AlbumBlocker $blocker, AdminActionAlerts $alerts, string $id): RedirectResponse
    {
        $admin = Admin::signedIn($request);
        $album = Album::query()->select(['id'])->findOrFail($id);

        $max = (int) config('ftdsk.reports.explanation_max_length');
        $validated = $request->validate([
            'facts' => ['required', 'string', 'max:'.$max],
            'basis' => ['required', 'string', 'max:'.$max],
            'report_id' => ['nullable', 'string'],
        ], [
            'facts.*' => __('admin.block.facts_required', ['max' => $max]),
            'basis.*' => __('admin.block.basis_required', ['max' => $max]),
        ]);

        // Pranešimas – tik šio albumo ir dar nespręstas: kitaip vieno pranešimo sprendimas atsidurtų kito albumo istorijoje
        // arba būtų perrašytas jau priimtas sprendimas (ir pranešėjas gautų antrą laišką).
        $report = ($validated['report_id'] ?? null) === null ? null
            : ContentReport::query()->where('album_id', $album->id)->findOrFail((string) $validated['report_id']);
        abort_if($report !== null && $report->status !== ReportStatus::New, 409);

        if ($blocker->block($request, $admin, $album, self::sentence($validated['facts']), self::sentence($validated['basis']), $report)) {
            defer(fn () => $alerts->performed($admin, AdminAction::BlockAlbum, $album));
        }

        return $report === null
            ? redirect()->route('admin.albums.show', ['id' => $album->id])
            : redirect()->route('admin.reports.show', ['id' => $report->id]);
    }

    /**
     * Laiškų šablonai deda tašką patys: tekstas – be galinių skyrybos ženklų ir tarpų.
     */
    private static function sentence(string $text): string
    {
        return rtrim(trim($text), " \t\n\r.;");
    }
}
