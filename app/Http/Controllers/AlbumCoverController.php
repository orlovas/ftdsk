<?php

namespace App\Http\Controllers;

use App\Jobs\PrepareShareImages;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumScreen;
use App\Storage\PreviewStore;
use App\Support\PhotoOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fotografo ekranas: kuri nuotrauka yra galerijos viršelis (D-121). Rinktis galima tik iš to, ką svečias mato
 * (Album::visiblePhotos); kuri rodoma, sprendžia Album::coverAmong. Savininką tikrina EnsureAlbumOwner.
 */
class AlbumCoverController extends Controller
{
    public function edit(Album $album, PreviewStore $previews): View
    {
        $photos = $album->visiblePhotos()->with('previews')->get();
        $tiles = PhotoOrder::sort($photos, $album->sort_mode)->map(fn (Photo $photo) => [
            'id' => $photo->id,
            'thumb' => $previews->url($photo->variantKey('thumb')),
            'width' => (int) $photo->width,
            'height' => (int) $photo->height,
            'style' => $photo->tileStyle(),
            'seq' => (int) $photo->uploaded_seq,
        ]);
        // Rodoma galerijos tvarka, o numatytasis viršelis – pirmoji įkelta (kaip galerijoje ir sąraše).
        $cover = $album->coverAmong($tiles->sortBy('seq')->values());

        return view('app.cover', [
            'album' => $album,
            'tiles' => $tiles,
            'cover' => $cover,
            'state' => match (true) {
                $album->cover_photo_id === null => 'default',
                $album->cover_photo_id === ($cover['id'] ?? null) => 'chosen',
                default => 'waiting',
            },
        ]);
    }

    /**
     * „photo“ – nuotraukos ULID arba tuščia reikšmė („grąžinti pirmąją“).
     */
    public function update(Request $request, Album $album, AlbumScreen $screen): RedirectResponse|JsonResponse
    {
        $invalid = __('ftdsk.cover.invalid');
        $photo = $request->validate(
            ['photo' => ['present', 'nullable', 'string', 'ulid']],
            ['photo.*' => $invalid],
        )['photo'];

        DB::transaction(function () use ($album, $photo, $invalid): void {
            // Paskyros eilutė užrakinama, kaip PhotoTransitions: kitaip tuo pat metu priimtas failas tuo pačiu vardu
            // galėtų pakeisti nuotrauką tarp patikrinimo ir įrašymo, ir pasirinkimas liktų senojoje eilutėje.
            Account::query()->lockForUpdate()->findOrFail($album->account_id);

            if ($photo !== null && ! $album->visiblePhotos()->whereKey($photo)->exists()) {
                throw ValidationException::withMessages(['photo' => $invalid]);
            }

            // Užklausa, ne $album->save(): modelis užkrautas prieš užraktą, ir „nepasikeitusi“ reikšmė nebūtų įrašyta.
            Album::query()->whereKey($album->id)->update(['cover_photo_id' => $photo]);
        });

        PrepareShareImages::dispatch($album->id);

        // Albumo ekranas (JSON) perkelia „Viršelis“ ženklą ir miniatiūrą nustatymuose.
        return $request->wantsJson()
            ? response()->json(['cover' => $screen->cover($album->refresh())])
            : redirect()->route('app.albums.cover', ['album' => $album->id])->with('cover_saved', true);
    }
}
