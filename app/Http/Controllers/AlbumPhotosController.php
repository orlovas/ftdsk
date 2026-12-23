<?php

namespace App\Http\Controllers;

use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Services\AlbumScreen;
use App\Services\PhotoTransitions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Fotografo albumo ekranas: nuotraukos skyriais, kaip jas mato svečias, ir pažymėtų trynimas (F2). Ką ekranas rodo,
 * surenka AlbumScreen; trina tik PhotoTransitions. Savininką tikrina EnsureAlbumOwner.
 */
class AlbumPhotosController extends Controller
{
    /** „?section=“ – vienas skyrius; tuščia reikšmė – nuotraukos be aplanko. */
    public function index(Request $request, Album $album, AlbumScreen $screen): View
    {
        $section = null;

        if ($request->query->has('section')) {
            $value = $request->query->all()['section'];
            abort_unless($value === null || is_string($value), 404);
            $section = (string) $value;
        }

        return view('app.photos', $screen->of($album, $section));
    }

    public function destroy(Request $request, Album $album, PhotoTransitions $transitions): RedirectResponse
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

        return redirect()->route('app.albums.photos', ['album' => $album->id])->with('photos_deleted', $deleted);
    }
}
