<?php

namespace App\Http\Controllers;

use App\Enums\GuestAccess;
use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Services\GalleryAccess;
use App\Storage\OriginalStore;
use App\Storage\PreviewStore;
use App\Support\PublicLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Viešas galerijos puslapis ftd.sk/{fotografas}/{galerija} ir vienos nuotraukos peržiūra
 * ftd.sk/{fotografas}/{galerija}/{nuotrauka} (B-02, 0.5; D-121), taip pat originalo atsisiuntimas. Randamas tik
 * paskelbtas, ne šiukšlinėje esantis albumas su režimu; albumas be režimo (senas juodraštis, NULL) – 404.
 * Ką svečias gali (matyti, atsisiųsti, nieko), sprendžia GalleryAccess (D-131, D-132, D-139). Kol svečias negali
 * matyti, atsakyme nėra nė vieno peržiūros adreso (D-140): peržiūros Bunny vieši, saugo tik neatspėjamas raktas.
 */
class GalleryController extends Controller
{
    public function show(Request $request, string $photographer, string $gallery, PreviewStore $previews, GalleryAccess $guests): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if ($access === GuestAccess::Locked) {
            return $this->noindex(response()->view('gallery.locked', ['album' => $album, 'photographer' => $photographer]));
        }

        if (! $access->canView()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        $tiles = $this->tiles($album, $photographer, $previews);

        return $this->noindex(response()->view('gallery.show', [
            'album' => $album,
            'photographer' => $photographer,
            'author' => $this->author($album->account),
            'cover' => $tiles->first(),
            'tiles' => $tiles,
        ]));
    }

    /**
     * Viena nuotrauka ant juodo fono (D-121), be JS: kaimynai – paprastos nuorodos. Kaimynus duoda tas pats sąrašas
     * kaip tinkleliui, todėl tvarka ir tai, kurios nuotraukos matomos, abiejuose puslapiuose niekada neišsiskiria.
     */
    public function photo(Request $request, string $photographer, string $gallery, string $photo, PreviewStore $previews, GalleryAccess $guests): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if (! $access->canView()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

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
            // Tik peržiūros leidimas (laikinas slaptažodis, D-139): mygtuko „Išsaugoti nuotrauką“ nėra.
            'download' => $access->canDownload()
                ? route('gallery.photo.download', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => $photo])
                : null,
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
     * Originalas: atskirai tikrinama, ar svečias gali atsisiųsti (ne tik matyti: laikinas slaptažodis duoda tik
     * peržiūrą, D-139) ir ar nuotrauka matoma puslapyje; tik tada išduodama pasirašyta saugyklos nuoroda
     * (D-033, D-141). Be JS tai paprastas nukreipimas: naršyklė pati atsisiunčia failą, o programa baitų nemato
     * (4 invariantas). Su „Accept: application/json“ ta pati nuoroda
     * grąžinama JSON: ją naudoja telefono meniu „Pasidalinti“ (D-077), kuriam failą reikia turėti rankose.
     */
    public function download(Request $request, string $photographer, string $gallery, string $photo, OriginalStore $originals, GalleryAccess $guests): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        // Prieš bet kokią nuotraukos paiešką ir abiem atsakymo pavidalams (nukreipimui ir JSON) vienodai.
        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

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

    /**
     * Svečio įvestas slaptažodis (nuolatinis arba laikinas). Bandymų riba – vienam albumui iš vieno tinklo
     * (GalleryAccess::network()); kol ji pasiekta, atmetamas ir teisingas slaptažodis, kad spėliojimas nesitęstų.
     * Bandymas skaičiuojamas prieš tikrinimą: lygiagrečios užklausos negauna daugiau bandymų nei riba.
     */
    public function unlock(Request $request, string $photographer, string $gallery, GalleryAccess $guests): RedirectResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $back = route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]);
        $limit = 'gallery-password:'.$album->id.'|'.$guests->network((string) $request->ip());
        $attempts = RateLimiter::hit($limit, (int) config('ftdsk.gallery_access.decay_seconds'));

        if ($attempts > (int) config('ftdsk.gallery_access.max_attempts')) {
            throw ValidationException::withMessages(['password' => __('ftdsk.gallery.locked.too_many', [
                'minutes' => max(1, (int) ceil(RateLimiter::availableIn($limit) / 60)),
            ])])->redirectTo($back);
        }

        // Tik iš formos turinio: slaptažodis adrese patektų į serverių žurnalus.
        $password = $request->post('password');

        if (! is_string($password) || ! $guests->unlock($album, $request->session(), $password)) {
            throw ValidationException::withMessages(['password' => __('ftdsk.gallery.locked.wrong')])->redirectTo($back);
        }

        RateLimiter::clear($limit);
        // Naujas sesijos identifikatorius: iš anksto pakištas slapukas negauna įvesto slaptažodžio teisių.
        $request->session()->regenerate();

        // Atėjęs iš nuorodos į vieną nuotrauką grįžta į ją, bet tik jei ji šios galerijos.
        $intended = $request->session()->pull('url.intended');

        return redirect()->to(is_string($intended) && str_starts_with($intended, $back.'/') ? $intended : $back);
    }

    /**
     * Svečias negali to, ko prašo (nuotraukos puslapis ar originalas). Scenarijui (JSON) – tik 403, be jokios
     * nuorodos. Naršyklei: be slaptažodžio – į galerijos puslapį su slaptažodžio laukeliu, įsimenant nuotraukos
     * puslapį (ne atsisiuntimą), kad po slaptažodžio svečias grįžtų į jį; uždaryta – puslapis „galerija uždaryta“;
     * turintis tik peržiūrą, bet prašantis originalo – 403.
     */
    private function refuse(Request $request, Album $album, GuestAccess $access, string $photographer): BaseResponse
    {
        if ($request->wantsJson()) {
            abort(403);
        }

        return match ($access) {
            GuestAccess::Locked => $request->routeIs('gallery.photo')
                ? redirect()->guest(route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]))
                : redirect()->route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]),
            GuestAccess::Closed => $this->noindex(response()->view('gallery.closed', ['album' => $album], 403)),
            default => abort(403),
        };
    }

    /**
     * Fotografo blokas galerijos pabaigoje (D-121). Kas neįrašyta – null. Nuorodos dar kartą praeina PublicLink:
     * net jei duomenų bazėje atsidurtų svetima schema (javascript:, data: ...), į puslapį ji nepateks.
     *
     * @return array{name: string|null, website: string|null, website_label: string|null, instagram: string|null, instagram_url: string|null, booking: string|null}
     */
    private function author(Account $account): array
    {
        $website = PublicLink::address($account->website_url);
        $instagram = PublicLink::instagramName($account->instagram);

        return [
            'name' => $account->display_name,
            'website' => $website,
            'website_label' => $website === null ? null : PublicLink::host($website),
            'instagram' => $instagram,
            'instagram_url' => $instagram === null ? null : PublicLink::instagramAddress($instagram),
            'booking' => PublicLink::address($account->booking_url),
        ];
    }

    private function publishedAlbum(string $photographer, string $gallery): Album
    {
        $account = Account::query()->where('slug', $photographer)->first();

        $album = $account === null ? null : Album::query()
            ->where('account_id', $account->id)
            ->where('slug', $gallery)
            ->whereNotNull('published_at')
            ->whereNull('trashed_at')
            ->whereNotNull('access_mode')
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
