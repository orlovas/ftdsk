<?php

namespace App\Admin\Http\Controllers;

use App\Admin\AlbumTable;
use App\Admin\ReportTable;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Models\Admin;
use App\Models\Album;
use App\Services\ActionLog;
use App\Support\DisplayTime;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * C2: vieno albumo kortelė (R2, D-272): eilutė kaip albumų sąraše, blokavimo būsena ir priežastis, šio albumo pranešimai,
 * blokavimo ir nuėmimo formos (owner). Tik skaito; peržiūra – į žurnalą (D-205).
 */
final class AlbumController
{
    public function __invoke(Request $request, ActionLog $log, string $id): View
    {
        $album = AlbumTable::query()->addSelect(['blocked_at', 'blocked_reason', 'blocked_report_id'])->findOrFail($id);

        $log->viewed($request, LoggedAction::ViewAlbum, $album);

        $role = Admin::signedIn($request)->role;
        $reports = ReportTable::query()->where('album_id', $album->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        return view('admin.album', [
            'album' => $album,
            'columns' => AlbumTable::columns(),
            'rows' => AlbumTable::rows([$album]),
            'blockedAt' => DisplayTime::format($album->blocked_at),
            'reportColumns' => ReportTable::columns(),
            'reportRows' => ReportTable::rows($reports),
            'canBlock' => AdminAction::BlockAlbum->allows($role),
            'canUnblock' => AdminAction::UnblockAlbum->allows($role),
        ]);
    }
}
