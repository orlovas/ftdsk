<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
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

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:'.(int) config('ftdsk.reports.explanation_max_length')],
            'report_id' => ['nullable', 'string'],
        ], ['reason.*' => __('admin.block.reason_required', ['max' => (int) config('ftdsk.reports.explanation_max_length')])]);

        // Pranešimas – tik šio albumo: kitaip vieno pranešimo sprendimas atsidurtų kito albumo istorijoje.
        $report = ($validated['report_id'] ?? null) === null ? null
            : ContentReport::query()->where('album_id', $album->id)->findOrFail($validated['report_id']);

        if ($blocker->block($request, $admin, $album, trim($validated['reason']), $report)) {
            defer(fn () => $alerts->performed($admin, AdminAction::BlockAlbum, $album));
        }

        return $report === null
            ? redirect()->route('admin.albums.show', ['id' => $album->id])
            : redirect()->route('admin.reports.show', ['id' => $report->id]);
    }
}
