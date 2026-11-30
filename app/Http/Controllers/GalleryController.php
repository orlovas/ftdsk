<?php

namespace App\Http\Controllers;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Storage\OriginalStore;
use App\Storage\PreviewStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Viešas galerijos puslapis ftd.sk/{fotografas}/{galerija} ir vienos nuotraukos peržiūra
 * ftd.sk/{fotografas}/{galerija}/{nuotrauka} (B-02, 0.5; D-121), taip pat originalo atsisiuntimas. Atidaromas tik
 * paskelbtas, ne šiukšlinėje esantis albumas su režimu „open“. Kiti režimai (slaptažodis, uždarytas, laikinas
 * slaptažodis be atsisiuntimo, D-139) ateina PR 4c; iki tol albumas be režimo (senas juodraštis, NULL)
 * traktuojamas kaip uždarytas.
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
            'download' => route('gallery.photo.download', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => $photo]),
            // public/js/photo.js: tekstai ir laikas, po kurio naršyklės atsisakymas reiškia „paspaudimas pasibaigė“.
            'script' => [
                'saving' => __('ftdsk.gallery.saving'),
                'ready' => __('ftdsk.gallery.save_ready'),
                'retryAfterMs' => (int) config('ftdsk.download.share_retry_after_ms'),
                'lockMs' => (int) config('ftdsk.download.share_lock_ms'),
            ],
        ]));
    }

    /**
     * Originalas: tikrinama ta pati prieiga kaip peržiūrai (albumas atviras, nuotrauka matoma puslapyje), paskui
     * išduodama pasirašyta saugyklos nuoroda (D-033, D-141). Be JS tai paprastas nukreipimas: naršyklė pati
     * atsisiunčia failą, o programa baitų nemato (4 invariantas). Su „Accept: application/json“ ta pati nuoroda
     * grąžinama JSON: ją naudoja telefono meniu „Pasidalinti“ (D-077), kuriam failą reikia turėti rankose.
     */
    public function download(Request $request, string $photographer, string $gallery, string $photo, OriginalStore $originals): BaseResponse
    {
        $album = $this->openAlbum($photographer, $gallery);
        $found = $this->visiblePhotos($album)->first(fn (Photo $candidate) => $candidate->id === $photo);

        if ($found === null) {
            abort(404);
        }

        $name = $found->downloadName();
        $type = $found->downloadContentType();
        $url = $originals->downloadUrl(
            $found->original_key,
            $name,
            $type,
            now()->addMinutes((int) config('ftdsk.download.url_ttl_minutes')),
        );

        $response = $request->wantsJson()
            ? response()->json(['url' => $url, 'name' => $name, 'type' => $type])
            : redirect()->away($url);

        // Nuoroda trumpalaikė ir vienam žmogui: nei naršyklės, nei tarpinės talpyklos jos laikyti neturi.
        // Tas pats adresas atsako dviem pavidalais, todėl ir Vary.
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Vary', 'Accept');

        return $this->noindex($response);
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
        return $this->visiblePhotos($album)
            ->map(fn (Photo $photo) => $this->tile($photo, $album, $photographer, $previews))
            ->values();
    }

    /**
     * Nuotraukos, kurias svečias mato, albumo tvarka: tinklelis, peržiūra ir atsisiuntimas imasi tik iš čia, todėl
     * to, ko puslapyje nėra, negalima nei atidaryti, nei atsisiųsti. Be pločio, aukščio (D-127) ar be abiejų
     * variantų nuotrauka neberodoma: naršyklė negalėtų užrezervuoti vietos.
     *
     * @return Collection<int, Photo>
     */
    private function visiblePhotos(Album $album): Collection
    {
        return $album->photos()
            ->whereNull('deleted_at')
            ->where('status', PhotoStatus::Ready)
            ->with('previews')
            ->orderBy('uploaded_seq')
            ->orderBy('id')
            ->get()
            ->filter(fn (Photo $photo) => $photo->previews->contains('variant', 'thumb')
                && $photo->previews->contains('variant', 'view')
                && $photo->width
                && $photo->height)
            ->values();
    }

    /**
     * Viena miniatiūra (nuotrauka jau praėjo visiblePhotos patikrą).
     *
     * @return array{id: string, url: string, thumb: string, view: string, width: int, height: int, color: string|null, style: string}
     */
    private function tile(Photo $photo, Album $album, string $photographer, PreviewStore $previews): array
    {
        return [
            'id' => $photo->id,
            'url' => route('gallery.photo', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => $photo->id]),
            'thumb' => $previews->url($this->variantKey($photo, 'thumb')),
            'view' => $previews->url($this->variantKey($photo, 'view')),
            'width' => (int) $photo->width,
            'height' => (int) $photo->height,
            'color' => $photo->avg_color,
            // Ir tinklelis, ir peržiūra rezervuoja vietą iš proporcijos ir užlieja ją vidutine spalva (D-127).
            'style' => '--ratio: '.round((int) $photo->width / (int) $photo->height, 4)
                .($photo->avg_color === null ? '' : '; background-color: '.$photo->avg_color),
        ];
    }

    private function variantKey(Photo $photo, string $variant): string
    {
        // Čia patenka tik tos nuotraukos, kurias praleido visiblePhotos: be abiejų variantų jos nepatektų.
        return $photo->previews->firstWhere('variant', $variant)->key;
    }

    /**
     * @template T of BaseResponse
     *
     * @param  T  $response
     * @return T
     */
    private function noindex(BaseResponse $response): BaseResponse
    {
        // Galerijų paieškos sistemoms nerodome (B-02, 0.5): ir antraštė, ir <meta> pačiame puslapyje.
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
