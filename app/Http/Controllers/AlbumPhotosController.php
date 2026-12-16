<?php

namespace App\Http\Controllers;

use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Models\Photo;
use App\Services\PhotoTransitions;
use App\Storage\PreviewStore;
use App\Support\PhotoOrder;
use App\Support\Sections;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Fotografo ekranas: vienos ar kelių nuotraukų trynimas (F2). Rodoma tai, ką mato svečias (Album::visiblePhotos);
 * trina tik PhotoTransitions. Savininką tikrina EnsureAlbumOwner.
 */
class AlbumPhotosController extends Controller
{
    public function index(Album $album, PreviewStore $previews): View
    {
        return view('app.photos', [
            'album' => $album,
            // Ta pati tvarka kaip galerijoje: pasirinktas rikiavimas, tada skyriai (D-367).
            'tiles' => Sections::sort(PhotoOrder::sort($album->visiblePhotos()->with('previews')->get(), $album->sort_mode)->map(fn (Photo $photo) => [
                'id' => $photo->id,
                'name' => $photo->original_name,
                'section' => Sections::of($photo->original_name),
                'thumb' => $previews->url($photo->variantKey('thumb')),
                'width' => (int) $photo->width,
                'height' => (int) $photo->height,
                'style' => $photo->tileStyle(),
            ]), $album->section_order ?? []),
        ]);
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
