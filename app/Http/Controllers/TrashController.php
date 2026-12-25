<?php

namespace App\Http\Controllers;

use App\Exceptions\QuotaExceeded;
use App\Http\CurrentDevice;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumScreen;
use App\Services\AlbumTrash;
use App\Services\PhotoTransitions;
use App\Storage\PreviewStore;
use App\Support\DisplayTime;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Fotografo šiukšlinė (F3, D-358): galerijos ir nuotraukos, kurias dar galima atkurti. Maršrutus su {album} saugo
 * EnsureAlbumOwner; perkelta galerija pro jį nepraeina, todėl ją atkuriant savininkas tikrinamas čia.
 */
class TrashController extends Controller
{
    /** Šiukšlinėje esančios paskyros galerijos ir galerijos, kuriose yra ištrintų nuotraukų. */
    public function index(Request $request): View
    {
        $account = CurrentDevice::of($request)->account;
        $photos = fn ($query) => $query->inTrash()->whereIn('status', ['processing', 'ready']);
        $raw = fn ($query) => $query->inTrash();

        return view('app.trash', [
            'albums' => Album::query()->inTrash()->where('account_id', $account->id)->orderByDesc('trashed_at')->get()
                ->map(fn (Album $album) => ['id' => $album->id, 'title' => $album->title, 'until' => DisplayTime::trashUntil($album->trashed_at)]),
            'withPhotos' => Album::query()->whereNull('trashed_at')->where('account_id', $account->id)
                ->whereHas('photos', $photos)->withCount(['photos as trashed_count' => $photos])->orderByDesc('id')->get(),
            'withRaw' => Album::query()->whereNull('trashed_at')->where('account_id', $account->id)
                ->whereHas('rawFiles', $raw)->withCount(['rawFiles as trashed_count' => $raw])->orderByDesc('id')->get(),
        ]);
    }

    public function restoreAlbum(Request $request, string $album, AlbumTrash $trash): RedirectResponse
    {
        $found = Album::query()->inTrash()
            ->where('account_id', CurrentDevice::of($request)->account_id)
            ->findOrFail($album);

        try {
            if (! $trash->restore($found)) {
                // Tarp sąrašo ir paspaudimo pasibaigė terminas: sąraše jos nebėra, „atkurta“ nesakome.
                return redirect()->route('app.trash');
            }
        } catch (QuotaExceeded $e) {
            // RAW vieta skaičiuojama atskirai: atlaisvinus nuotraukų vietą galerija vis tiek netilptų.
            $message = $e->raw ? 'ftdsk.raw.no_space' : 'ftdsk.albums.trash.no_space';

            return redirect()->route('app.trash')->withErrors(['trash' => __($message)]);
        }

        return redirect()->route('app.trash')->with('trash_restored', $found->title);
    }

    /** Patvirtinimo ekranas prieš perkeliant galeriją į šiukšlinę. */
    public function confirm(Album $album): View
    {
        return view('app.delete-album', ['album' => $album, 'days' => (int) config('ftdsk.trash.days')]);
    }

    public function trashAlbum(Request $request, Album $album, AlbumTrash $trash): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.*' => __('ftdsk.albums.trash.not_confirmed')]);

        $trash->trash($album);

        return redirect()->route('app.trash')->with('album_trashed', $album->title);
    }

    public function photos(Album $album, PreviewStore $previews): View
    {
        return view('app.trash-photos', [
            'album' => $album,
            'tiles' => $album->photos()->inTrash()->whereIn('status', ['processing', 'ready'])->with('previews')
                ->orderByDesc('deleted_at')->orderBy('id')->get()
                ->map(fn (Photo $photo) => [
                    'id' => $photo->id,
                    'name' => $photo->original_name,
                    // Ištrinta dar apdorojama nuotrauka peržiūros neturi.
                    'thumb' => $photo->previews->firstWhere('variant', 'thumb') === null
                        ? null : $previews->url($photo->variantKey('thumb')),
                    'until' => DisplayTime::trashUntil($photo->deleted_at),
                    // Be proporcijos plytelė susispaustų iki juostelės. Dar neapdorotos matmenys nežinomi.
                    'style' => (int) $photo->height > 0 ? $photo->tileStyle() : '--ratio: 1',
                ]),
        ]);
    }

    public function restorePhotos(Request $request, Album $album, PhotoTransitions $transitions, AlbumScreen $screen): RedirectResponse|JsonResponse
    {
        $none = __('ftdsk.albums.trash.none_selected');
        $valid = $request->validate(
            [
                'photos' => ['required', 'array', 'max:'.(int) config('ftdsk.upload.max_plan_files')],
                'photos.*' => ['string', 'ulid'],
            ],
            ['photos.*' => $none, 'photos.required' => $none],
        );
        $back = redirect()->route('app.albums.trash', ['album' => $album->id]);

        try {
            $restored = $transitions->restore($album, array_values($valid['photos']));
        } catch (QuotaExceeded) {
            $full = __('ftdsk.albums.trash.no_space');

            return $request->wantsJson() ? response()->json(['message' => $full], 409) : $back->withErrors(['trash' => $full]);
        }

        // „Atkurti“ albumo ekrane (album-select.js).
        return $request->wantsJson()
            ? response()->json(['restored' => $restored] + $screen->numbers($album))
            : $back->with('photos_restored', $restored);
    }
}
