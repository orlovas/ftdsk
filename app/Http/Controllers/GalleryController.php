<?php

namespace App\Http\Controllers;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Storage\PreviewStore;
use Illuminate\Http\Response;

/**
 * Viešas galerijos puslapis ftd.sk/{fotografas}/{galerija} (B-02, 0.5; D-121). Atidaromas tik paskelbtas, ne šiukšlinėje
 * esantis albumas su režimu „open“. Kiti režimai (slaptažodis, uždarytas) ateina PR 4c; iki tol albumas be režimo
 * (senas juodraštis, NULL) traktuojamas kaip uždarytas.
 */
class GalleryController extends Controller
{
    public function show(string $photographer, string $gallery, PreviewStore $previews): Response
    {
        $account = Account::query()->where('slug', $photographer)->first();

        $album = $account === null ? null : Album::query()
            ->where('account_id', $account->id)
            ->where('slug', $gallery)
            ->whereNotNull('published_at')
            ->whereNull('trashed_at')
            ->where('access_mode', AccessMode::Open)
            ->first();

        if ($album === null) {
            abort(404);
        }

        $photos = $album->photos()
            ->whereNull('deleted_at')
            ->where('status', PhotoStatus::Ready)
            ->with('previews')
            ->orderBy('uploaded_seq')
            ->orderBy('id')
            ->get();

        $tiles = $photos
            ->map(fn (Photo $photo) => $this->tile($photo, $previews))
            ->filter()
            ->values();

        return response()
            ->view('gallery.show', [
                'album' => $album,
                'photographer' => $photographer,
                'cover' => $tiles->first(),
                'tiles' => $tiles,
            ])
            // Galerijų paieškos sistemoms nerodome (B-02, 0.5): ir antraštė, ir <meta> pačiame puslapyje.
            ->header('X-Robots-Tag', 'noindex');
    }

    /**
     * Viena miniatiūra: be pločio ir aukščio (D-127) naršyklė negalėtų užrezervuoti vietos, todėl nuotrauka be jų
     * ar be abiejų variantų puslapyje neberodoma.
     *
     * @return array{thumb: string, view: string, width: int, height: int, ratio: float, color: string|null}|null
     */
    private function tile(Photo $photo, PreviewStore $previews): ?array
    {
        $thumb = $photo->previews->firstWhere('variant', 'thumb');
        $view = $photo->previews->firstWhere('variant', 'view');

        if ($thumb === null || $view === null || ! $photo->width || ! $photo->height) {
            return null;
        }

        return [
            'thumb' => $previews->url($thumb->key),
            'view' => $previews->url($view->key),
            'width' => $photo->width,
            'height' => $photo->height,
            'ratio' => round($photo->width / $photo->height, 4),
            'color' => $photo->avg_color,
        ];
    }
}
