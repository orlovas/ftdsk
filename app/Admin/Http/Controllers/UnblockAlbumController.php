<?php

namespace App\Admin\Http\Controllers;

use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Models\Admin;
use App\Models\Album;
use App\Services\AlbumBlocker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

/**
 * R2: operatorius nuima blokavimą (D-272, D-305: laukai į null, istorija – action_log). Owner, šviežias kodas.
 */
final class UnblockAlbumController
{
    public function __invoke(Request $request, AlbumBlocker $blocker, AdminActionAlerts $alerts, string $id): RedirectResponse
    {
        $admin = Admin::signedIn($request);
        $album = Album::query()->select(['id'])->findOrFail($id);

        if ($blocker->unblock($request, $admin, $album)) {
            defer(fn () => $alerts->performed($admin, AdminAction::UnblockAlbum, $album));
        }

        return redirect()->route('admin.albums.show', ['id' => $album->id]);
    }
}
