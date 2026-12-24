<?php

namespace App\Http\Controllers;

use App\Jobs\PrepareShareImages;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumScreen;
use App\Storage\PreviewStore;
use App\Support\CoverFrame;
use App\Support\PhotoOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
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
            'view' => $previews->url($photo->variantKey('view')),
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
            'editor' => $cover === null ? null : $this->editor($album, $cover, $tiles),
            'state' => match (true) {
                $album->cover_photo_id === null => 'default',
                $album->cover_photo_id === ($cover['id'] ?? null) => 'chosen',
                default => 'waiting',
            },
        ]);
    }

    /**
     * Redaktoriaus pradžia (public/js/cover.js) – tai, ką dabar mato svečias (CoverFrame::shown).
     *
     * @param  array<string, mixed>  $cover
     * @param  Collection<int, covariant array<string, mixed>>  $tiles
     * @return array<string, mixed>
     */
    private function editor(Album $album, array $cover, Collection $tiles): array
    {
        $shown = CoverFrame::shown($album, $cover, $tiles);

        return [
            'photo' => $cover['id'],
            'phonePhoto' => $shown['phone']['id'] === $cover['id'] ? null : $shown['phone']['id'],
            'phoneFrame' => $shown['phoneFrame'],
            'desktopFrame' => $shown['desktopFrame'],
            'photos' => $tiles->mapWithKeys(fn (array $tile) => [
                $tile['id'] => Arr::only($tile, ['view', 'width', 'height'])
                    + ['mode' => CoverFrame::defaultPhoneMode($tile['width'], $tile['height'])],
            ])->all(),
            'step' => (int) config('ftdsk.cover.key_step_pixels'),
        ];
    }

    /**
     * „photo“ – nuotraukos ULID arba tuščia reikšmė („grąžinti pirmąją“). Neprivalomi „phone_photo“, „phone_frame“ ir
     * „desktop_frame“ – kadras (CoverFrame).
     */
    public function update(Request $request, Album $album, AlbumScreen $screen): RedirectResponse|JsonResponse
    {
        $invalid = __('ftdsk.cover.invalid');
        $input = $request->validate(
            ['photo' => ['present', 'nullable', 'string', 'ulid']] + CoverFrame::rules(),
            array_fill_keys(['photo.*', 'phone_photo.*', 'desktop_frame.*', 'desktop_frame.*.*', 'phone_frame.*', 'phone_frame.*.*'], $invalid),
        );
        $photo = $input['photo'];

        DB::transaction(function () use ($album, $photo, $input, $invalid): void {
            // Paskyros eilutė užrakinama, kaip PhotoTransitions: kitaip tuo pat metu priimtas failas tuo pačiu vardu
            // galėtų pakeisti nuotrauką tarp patikrinimo ir įrašymo, ir pasirinkimas liktų senojoje eilutėje.
            Account::query()->lockForUpdate()->findOrFail($album->account_id);

            foreach (['photo' => $photo, 'phone_photo' => $input['phone_photo'] ?? null] as $field => $id) {
                if ($id !== null && ! $album->visiblePhotos()->whereKey($id)->exists()) {
                    throw ValidationException::withMessages([$field => $invalid]);
                }
            }

            // Perskaitoma iš naujo: $album užkrautas prieš užraktą, ir „nepasikeitusi“ reikšmė nebūtų įrašyta.
            $locked = Album::query()->findOrFail($album->id);
            $locked->forceFill(CoverFrame::columns($locked, $photo, $input))->save();
        });

        PrepareShareImages::dispatch($album->id);

        // Albumo ekranas (JSON) perkelia „Viršelis“ ženklą ir miniatiūrą nustatymuose.
        return $request->wantsJson()
            ? response()->json(['cover' => $screen->cover($album->refresh())])
            : redirect()->route('app.albums.cover', ['album' => $album->id])->with('cover_saved', true);
    }
}
