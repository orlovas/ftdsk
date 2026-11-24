<?php

namespace App\Http\Controllers;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Storage\PreviewStore;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Viešas galerijos puslapis ftd.sk/{fotografas}/{galerija} ir vienos nuotraukos peržiūra
 * ftd.sk/{fotografas}/{galerija}/{nuotrauka} (B-02, 0.5; D-121). Atidaromas tik paskelbtas, ne šiukšlinėje
 * esantis albumas su režimu „open“. Kiti režimai (slaptažodis, uždarytas) ateina PR 4c; iki tol albumas be režimo
 * (senas juodraštis, NULL) traktuojamas kaip uždarytas.
 */
class GalleryController extends Controller
{
    public function show(string $photographer, string $gallery, PreviewStore $previews): Response
    {
        $album = $this->openAlbum($photographer, $gallery);
        $tiles = $this->tiles($album, $photographer, $previews);

        return $this->noindex(response()->view('gallery.show', [
            'album' => $album,
            'photographer' => $photographer,
            'cover' => $tiles->first(),
            'tiles' => $tiles,
        ]));
    }

    /**
     * Viena nuotrauka ant juodo fono (D-121), be JS: kaimynai – paprastos nuorodos. Kaimynus duoda tas pats sąrašas
     * kaip tinkleliui, todėl tvarka ir tai, kurios nuotraukos matomos, abiejuose puslapiuose niekada neišsiskiria.
     */
    public function photo(string $photographer, string $gallery, string $photo, PreviewStore $previews): Response
    {
        $album = $this->openAlbum($photographer, $gallery);
        $tiles = $this->tiles($album, $photographer, $previews);
        $index = $tiles->search(fn (array $tile) => $tile['id'] === $photo);

        if ($index === false) {
            abort(404);
        }

        return $this->noindex(response()->view('gallery.photo', [
            'album' => $album,
            'tile' => $tiles[$index],
            'number' => $index + 1,
            'count' => $tiles->count(),
            'previous' => $index > 0 ? $tiles[$index - 1] : null,
            'next' => $tiles->get($index + 1),
            // Grįžtant į tinklelį naršyklė nušoka prie tos pačios miniatiūros (jos id – nuotraukos ULID).
            'back' => route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]).'#'.$tiles[$index]['id'],
        ]));
    }

    private function openAlbum(string $photographer, string $gallery): Album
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

        return $album;
    }

    /**
     * @return Collection<int, array{id: string, url: string, thumb: string, view: string, width: int, height: int, color: string|null, style: string}>
     */
    private function tiles(Album $album, string $photographer, PreviewStore $previews): Collection
    {
        return $album->photos()
            ->whereNull('deleted_at')
            ->where('status', PhotoStatus::Ready)
            ->with('previews')
            ->orderBy('uploaded_seq')
            ->orderBy('id')
            ->get()
            ->map(fn (Photo $photo) => $this->tile($photo, $album, $photographer, $previews))
            ->filter()
            ->values();
    }

    /**
     * Viena miniatiūra: be pločio ir aukščio (D-127) naršyklė negalėtų užrezervuoti vietos, todėl nuotrauka be jų
     * ar be abiejų variantų puslapyje neberodoma.
     *
     * @return array{id: string, url: string, thumb: string, view: string, width: int, height: int, color: string|null, style: string}|null
     */
    private function tile(Photo $photo, Album $album, string $photographer, PreviewStore $previews): ?array
    {
        $thumb = $photo->previews->firstWhere('variant', 'thumb');
        $view = $photo->previews->firstWhere('variant', 'view');

        if ($thumb === null || $view === null || ! $photo->width || ! $photo->height) {
            return null;
        }

        return [
            'id' => $photo->id,
            'url' => route('gallery.photo', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => $photo->id]),
            'thumb' => $previews->url($thumb->key),
            'view' => $previews->url($view->key),
            'width' => $photo->width,
            'height' => $photo->height,
            'color' => $photo->avg_color,
            // Ir tinklelis, ir peržiūra rezervuoja vietą iš proporcijos ir užlieja ją vidutine spalva (D-127).
            'style' => '--ratio: '.round($photo->width / $photo->height, 4)
                .($photo->avg_color === null ? '' : '; background-color: '.$photo->avg_color),
        ];
    }

    private function noindex(Response $response): Response
    {
        // Galerijų paieškos sistemoms nerodome (B-02, 0.5): ir antraštė, ir <meta> pačiame puslapyje.
        return $response->header('X-Robots-Tag', 'noindex');
    }
}
