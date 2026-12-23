<?php

namespace App\Http\Controllers;

use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Services\AlbumScreen;
use App\Services\PhotoTransitions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Fotografo albumo ekranas: nuotraukos skyriais, kaip jas mato svečias, ir pažymėtų trynimas (F2). Ką ekranas rodo,
 * surenka AlbumScreen; trina tik PhotoTransitions. Savininką tikrina EnsureAlbumOwner.
 */
class AlbumPhotosController extends Controller
{
    /** „?section=“ – vienas skyrius (tuščia reikšmė – nuotraukos be aplanko), „?guest=“ – vieno svečio pažymėtos. */
    public function index(Request $request, Album $album, AlbumScreen $screen): View
    {
        // Iš neapdorotos užklausos eilutės: $request->query apkarpo tarpus, o aplanko varde jie gale galimi.
        parse_str((string) $request->server->get('QUERY_STRING'), $query);
        $section = $query['section'] ?? null;
        $guest = $query['guest'] ?? null;
        abort_unless(($section === null || is_string($section)) && ($guest === null || is_string($guest)), 404);

        return view('app.photos', $screen->of($album, $section, $guest));
    }

    /** Forma be JS grįžta į ekraną; album-select.js (JSON) gauna ištrintų skaičių ir naujus ekrano skaičius. */
    public function destroy(Request $request, Album $album, PhotoTransitions $transitions, AlbumScreen $screen): RedirectResponse|JsonResponse
    {
        $none = __('ftdsk.albums.photos.none_selected');

        $valid = $request->validate(
            [
                'photos' => ['required', 'array', 'max:'.(int) config('ftdsk.upload.max_plan_files')],
                'photos.*' => ['string', 'ulid'],
                'confirm' => ['accepted'],
            ],
            ['photos.*' => $none, 'confirm.*' => __('ftdsk.albums.photos.not_confirmed')],
        );

        $ids = array_map(
            static fn (mixed $id): string => (string) $id,
            array_values($album->photos()
                ->whereIn('status', PhotoStatus::stored())
                ->whereKey($valid['photos'])
                ->pluck('id')
                ->all()),
        );

        $deleted = $ids === [] ? 0 : $transitions->delete($album, $ids);

        if ($request->wantsJson()) {
            return response()->json(['deleted' => $deleted] + $screen->numbers($album));
        }

        return redirect()->route('app.albums.photos', ['album' => $album->id])->with('photos_deleted', $deleted);
    }
}
