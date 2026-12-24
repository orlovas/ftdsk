<?php

namespace App\Http\Controllers;

use App\Enums\AccessMode;
use App\Enums\GuestAccess;
use App\Enums\ZipVariant;
use App\Http\Api\ApiError;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Models\RawFile;
use App\Services\GalleryAccess;
use App\Services\GuestDownloads;
use App\Services\GuestMarks;
use App\Services\GuestSessions;
use App\Services\LinkPreview;
use App\Storage\OriginalStore;
use App\Storage\PreviewStore;
use App\Support\CoverFrame;
use App\Support\DownloadPinScreen;
use App\Support\FavoritesScreen;
use App\Support\GalleryLinks;
use App\Support\LimitWait;
use App\Support\PhotoOrder;
use App\Support\PublicLink;
use App\Support\RawDownloadScreen;
use App\Support\Sections;
use App\Zip\ZipOffer;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Viešas galerijos puslapis ftd.sk/{fotografas}/{galerija} ir vienos nuotraukos peržiūra
 * ftd.sk/{fotografas}/{galerija}/{nuotrauka} (B-02, 0.5; D-121), taip pat originalo ir ZIP dalių atsisiuntimas. Randamas tik
 * paskelbtas, ne šiukšlinėje esantis albumas su režimu; albumas be režimo (senas juodraštis, NULL) – 404; užblokuotas
 * operatoriaus (D-272) – 451 „galerija neprieinama“.
 * Ką svečias gali (matyti, atsisiųsti, nieko), sprendžia GalleryAccess (D-131, D-132, D-139). Kol svečias negali
 * matyti, atsakyme nėra nė vieno peržiūros adreso (D-140): peržiūros Bunny vieši, saugo tik neatspėjamas raktas.
 * Viena išimtis – slaptažodžio puslapio og:image: atskiras sulietas paveikslas, iš kurio nuotraukos neatkursi (LinkPreview).
 * Kiekvienas atsisiuntimas eina ta pačia tvarka: teisė (canDownload), PIN ir el. paštas (askFirst), tik tada failas.
 */
class GalleryController extends Controller
{
    public function show(Request $request, string $photographer, string $gallery, PreviewStore $previews, GalleryAccess $guests, DownloadPinScreen $pins, LinkPreview $links): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());
        $address = GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]);

        if ($access === GuestAccess::Locked) {
            return $this->guestPage($album, response()->view('gallery.locked', ['album' => $album, 'photographer' => $photographer, 'preview' => $links->of($album, $address, passwordForm: true)]));
        }

        if (! $access->canView()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        $tiles = $this->tiles($album, $photographer, $previews);
        $sorted = Sections::sort($tiles, $album->section_order ?? []);
        // Pasirinkta fotografo arba pirmoji; tinklelio tvarka nuo to nesikeičia.
        // Numatytasis viršelis – pirmoji įkelta, kaip albumų sąraše, nuo tvarkos nepriklauso.
        $cover = $album->coverAmong($tiles->sortBy('seq')->values());

        return $this->guestPage($album, response()->view('gallery.show', [
            'album' => $album,
            'photographer' => $photographer,
            'preview' => $links->of($album, $address),
            'author' => $this->author($album->account),
            'cover' => $cover,
            // Telefono nuotrauka ir kadrai – tik iš tų pačių matomų plytelių.
            'framing' => $cover === null ? null : CoverFrame::shown($album, $cover, $tiles),
            'tiles' => $sorted,
            'anchors' => Sections::anchors($sorted),
            'zip' => $access->canDownload()
                ? GalleryLinks::route('gallery.zip', ['photographer' => $photographer, 'gallery' => $album->slug])
                : null,
            'favorites' => $guests->acceptsMarks($album, $access) ? FavoritesScreen::config($album, $photographer) : null,
            'pin' => $access->canDownload() ? $pins->config($album, $photographer, $request->session(), gallery: true) : null,
        ]));
    }

    /**
     * Viena nuotrauka ant juodo fono (D-121), be JS: kaimynai – paprastos nuorodos. Kaimynus duoda tas pats sąrašas
     * kaip tinkleliui, todėl tvarka ir tai, kurios nuotraukos matomos, abiejuose puslapiuose niekada neišsiskiria.
     */
    public function photo(Request $request, string $photographer, string $gallery, string $photo, PreviewStore $previews, GalleryAccess $guests, DownloadPinScreen $pins): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if (! $access->canView()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        $tiles = Sections::sort($this->tiles($album, $photographer, $previews), $album->section_order ?? []);
        $index = $tiles->search(fn (array $tile) => $tile['id'] === $photo);

        if ($index === false) {
            abort(404);
        }

        $tile = $tiles[$index];

        return $this->guestPage($album, response()->view('gallery.photo', [
            'album' => $album,
            'tile' => $tile,
            'number' => $index + 1,
            'count' => $tiles->count(),
            'previous' => $index > 0 ? $tiles[$index - 1] : null,
            'next' => $tiles->get($index + 1),
            // Grįžtant į tinklelį naršyklė nušoka prie tos pačios miniatiūros (jos id – nuotraukos ULID).
            'back' => GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]).'#'.$tile['id'],
            // Tik peržiūros leidimas (laikinas slaptažodis, D-139): mygtuko „Išsaugoti nuotrauką“ nėra.
            'download' => $access->canDownload()
                ? GalleryLinks::route('gallery.photo.download', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => $photo])
                : null,
            // Web size (D-283): ta pati teisė; nuotraukai, apdorotai prieš D-283 ir dar nepapildytai, nuorodos nėra.
            'webSize' => $access->canDownload() && $tile['web']
                ? GalleryLinks::route('gallery.photo.web', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => $photo])
                : null,
            'favorites' => $guests->acceptsMarks($album, $access) ? FavoritesScreen::config($album, $photographer) : null,
            'pin' => $access->canDownload() ? $pins->config($album, $photographer, $request->session(), gallery: false) : null,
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
     * Web size (D-283, D-133): 2048 px JPEG be metaduomenų iš peržiūrų saugyklos. Teisė ta pati kaip originalui
     * (laikinas slaptažodis – tik peržiūra), nuotrauka – tik matoma puslapyje. Nukreipimas: programa baitų nemato.
     */
    public function webSize(Request $request, string $photographer, string $gallery, string $photo, PreviewStore $previews, GalleryAccess $guests, GuestDownloads $taken): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        if (($asked = $this->askFirst($request, $album, $photographer, $guests, $taken, $this->photoPage($photographer, $album, $photo), single: true, web: true)) !== null) {
            return $asked;
        }

        $key = $album->visiblePhotos()->whereKey($photo)->first()?->previews()->where('variant', 'web')->value('key');

        if ($key === null) {
            abort(404);
        }

        $taken->record($album, $request->session(), 'web', photoId: $photo);
        // Peržiūrų adresas viešas ir be galiojimo (kaip „view“ puslapyje), todėl atsakymas nelaikomas jokioje talpykloje.
        $response = redirect()->away($previews->url((string) $key));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $this->noindex($response);
    }

    /**
     * Originalas: atskirai tikrinama, ar svečias gali atsisiųsti (ne tik matyti: laikinas slaptažodis duoda tik
     * peržiūrą, D-139) ir ar nuotrauka matoma puslapyje; tik tada išduodama pasirašyta saugyklos nuoroda
     * (D-033, D-141). Be JS tai paprastas nukreipimas: naršyklė pati atsisiunčia failą, o programa baitų nemato
     * (4 invariantas). Su „Accept: application/json“ ta pati nuoroda
     * grąžinama JSON: ją naudoja telefono meniu „Pasidalinti“ (D-077), kuriam failą reikia turėti rankose.
     */
    public function download(Request $request, string $photographer, string $gallery, string $photo, OriginalStore $originals, GalleryAccess $guests, GuestDownloads $taken): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        // Prieš bet kokią nuotraukos paiešką ir abiem atsakymo pavidalams (nukreipimui ir JSON) vienodai.
        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        if (($asked = $this->askFirst($request, $album, $photographer, $guests, $taken, $this->photoPage($photographer, $album, $photo), single: true)) !== null) {
            return $asked;
        }

        $found = $album->visiblePhotos()->whereKey($photo)->first();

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

        $taken->record($album, $request->session(), 'photo', photoId: $found->id);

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
     * Visos galerijos atsisiuntimas ZIP dalimis (D-039, D-041): kol kuri nors neparuošta, puslapis pats atsinaujina.
     * Svečio el. pašto neprašome, nebent galerija prašo jo prieš atsisiuntimą (askName). Tik su atsisiuntimo teise;
     * ką rodyti, sprendžia ZipOffer.
     * Web dydis (?size=web, WS2) siūlomas tik tada, kai jį turi visos matomos nuotraukos.
     */
    public function zip(Request $request, string $photographer, string $gallery, ZipOffer $offer, GalleryAccess $guests, GuestDownloads $taken): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        // Rodomas dydis – prieš PIN: „?size=web“, kai web dydžio nėra, rodo originalus, todėl jam reikia ir jų PIN.
        $web = $offer->of($album, ZipVariant::Web);
        $variant = $web === [] ? ZipVariant::Original : $this->zipVariant($request);

        if (($asked = $this->askFirst($request, $album, $photographer, $guests, $taken, $this->zipPage($photographer, $album, $variant), web: $variant === ZipVariant::Web)) !== null) {
            return $asked;
        }

        $address = ['photographer' => $photographer, 'gallery' => $album->slug];
        $query = $variant === ZipVariant::Web ? ['size' => $variant->value] : [];
        $original = $offer->of($album);
        $weight = fn (array $offered) => Number::fileSize(array_sum(array_column($offered, 'bytes')), maxPrecision: 1);
        $parts = array_map(fn (array $offered) => [
            'id' => $offered['part']?->id,
            'files' => $offered['files'],
            'size' => Number::fileSize($offered['bytes'], maxPrecision: 1),
            'url' => $offered['part'] === null ? null : GalleryLinks::route('gallery.zip.download', $address + ['part' => $offered['part']->id] + $query),
        ], $variant === ZipVariant::Web ? $web : $original);

        return $this->guestPage($album, response()->view('gallery.zip', [
            'album' => $album,
            'parts' => $parts,
            'variant' => $variant,
            'count' => array_sum(array_column($parts, 'files')),
            'sizes' => $web === [] ? [] : [
                ZipVariant::Original->value => GalleryLinks::route('gallery.zip', $address),
                ZipVariant::Web->value => GalleryLinks::route('gallery.zip', $address + ['size' => ZipVariant::Web->value]),
            ],
            // Abiejų dydžių svoris matomas, kad ir kuris pasirinktas.
            'weights' => [ZipVariant::Original->value => $weight($original), ZipVariant::Web->value => $weight($web)],
            'refresh' => in_array(null, array_column($parts, 'url'), true) ? (int) config('ftdsk.zip.page_refresh_seconds') : null,
            'back' => GalleryLinks::route('gallery.show', $address),
            // „Kopijuoti nuorodą“: puslapis be ?size.
            'link' => GalleryLinks::route('gallery.zip', $address),
        ]));
    }

    /**
     * Viena ZIP dalis: nukreipimas į pasirašytą saugyklos nuorodą (galioja ftdsk.zip.link_ttl_hours), baitai programa
     * neina. Dalis, kurios sąraše nebėra (pasikeitė albumas), grąžina į sąrašą.
     */
    public function zipPart(Request $request, string $photographer, string $gallery, string $part, ZipOffer $offer, OriginalStore $originals, GalleryAccess $guests, GuestDownloads $taken): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        $variant = $this->zipVariant($request);

        if (($asked = $this->askFirst($request, $album, $photographer, $guests, $taken, $this->zipPage($photographer, $album, $variant), web: $variant === ZipVariant::Web)) !== null) {
            return $asked;
        }

        $parts = $offer->of($album, $variant);

        foreach ($parts as $index => $offered) {
            if ($offered['part']?->id !== $part) {
                continue;
            }

            $response = redirect()->away($originals->downloadUrl(
                $offered['part']->key,
                // Vardas iš adreso dalies, ne iš pavadinimo: be tarpų ir lietuviškų raidžių visose sistemose.
                $album->slug.($variant === ZipVariant::Web ? '-web' : '').(count($parts) === 1 ? '' : '-'.($index + 1)).'.zip',
                'application/zip',
                now()->addHours((int) config('ftdsk.zip.link_ttl_hours')),
            ));
            $response->headers->set('Cache-Control', 'no-store');
            // Visos dalys – vienas įrašas: fotografui svarbu, kad svečias ėmė visą galeriją.
            $taken->record($album, $request->session(), 'zip');

            return $this->noindex($response);
        }

        // Pasenusi web dalis grąžina į web sąrašą: originalų sąraše svečias parsisiųstų kelis kartus daugiau.
        return $this->noindex(redirect($this->zipPage($photographer, $album, $variant)));
    }

    /**
     * Atrinktų nuotraukų (širdelių arba vieno skyriaus) sąrašas naršyklės atsisiuntimui (D-442, D-361): tik JSON,
     * be failų nuorodų (jas naršyklė ima per /{photo}/download arba /{photo}/web). Patikros – kaip zip(): teisė, PIN
     * (single: false, web pagal size), el. paštas.
     */
    public function selection(Request $request, string $photographer, string $gallery, GalleryAccess $guests, GuestDownloads $taken, GuestSessions $sessions, GuestMarks $marks): BaseResponse
    {
        $headers = ['Cache-Control' => 'no-store, private', 'Vary' => 'Accept'];

        if (! $request->wantsJson()) {
            return $this->noindex(response('', 406, $headers));
        }

        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if (! $access->canDownload()) {
            return $this->noindex(response()->json(['message' => ''], 403, $headers));
        }

        $size = $request->query('size', ZipVariant::Original->value);

        if (! is_string($size) || ! in_array($size, [ZipVariant::Original->value, ZipVariant::Web->value], true)) {
            return $this->noindex(ApiError::json('invalid_request', 422, headers: $headers));
        }

        $isWeb = $size === ZipVariant::Web->value;
        $showPage = GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]);

        if (($asked = $this->askFirst($request, $album, $photographer, $guests, $taken, $showPage, single: false, web: $isWeb)) !== null) {
            return $asked;
        }

        $scope = $request->query('scope');
        $section = $request->query('section');
        $withPreviews = $isWeb ? ['previews' => fn ($query) => $query->where('variant', ZipVariant::Web->value)] : [];

        if ($scope === 'favorites') {
            $guest = $sessions->current($album, $request->session());

            if ($guest === null) {
                return $this->noindex(ApiError::json('email_required', 403, headers: $headers));
            }

            $ids = $marks->ids($guest);
            $photos = $ids === [] ? collect() : $album->visiblePhotos()->whereKey($ids)->with($withPreviews)->get();
        } elseif ($scope === 'section' && is_string($section) && $section !== '') {
            $photos = $album->visiblePhotos()->with($withPreviews)->get()
                // Aplanko vardas gali baigtis tarpu, o užklausos parametrus TrimStrings jau apkarpė.
                ->filter(fn (Photo $photo): bool => Str::trim(Sections::of($photo->original_name)) === Str::trim($section));
        } else {
            return $this->noindex(ApiError::json('invalid_request', 422, headers: $headers));
        }

        $sorted = Sections::sort(
            PhotoOrder::sort($photos, $album->sort_mode)->map(fn (Photo $photo): array => [
                'photo' => $photo,
                'section' => Sections::of($photo->original_name),
            ]),
            $album->section_order ?? [],
        );

        $webFormat = (string) config('ftdsk.processing.variants.web.format');
        $files = [];

        foreach ($sorted as $item) {
            $photo = $item['photo'];
            $name = $photo->downloadName();

            if ($isWeb) {
                $preview = $photo->previews->firstWhere('variant', ZipVariant::Web->value);

                if ($preview === null) {
                    return $this->noindex(response()->json(['message' => ''], 404, $headers));
                }

                $dot = strrpos($name, '.');
                $stem = $dot === false || $dot === 0 || strlen($name) - $dot > 16 ? $name : substr($name, 0, $dot);
                $files[] = [
                    'id' => $photo->id,
                    'name' => $stem.'.'.$webFormat,
                    'bytes' => $preview->bytes,
                ];
            } else {
                $files[] = [
                    'id' => $photo->id,
                    'name' => $name,
                    'bytes' => (int) $photo->bytes,
                ];
            }
        }

        return $this->noindex(response()->json(['files' => $files], headers: $headers));
    }

    /** ZIP dalių sąrašas tam pačiam dydžiui. */
    private function zipPage(string $photographer, Album $album, ZipVariant $variant): string
    {
        return GalleryLinks::route('gallery.zip', ['photographer' => $photographer, 'gallery' => $album->slug]
            + ($variant === ZipVariant::Web ? ['size' => $variant->value] : []));
    }

    private function rawPage(string $photographer, Album $album): string
    {
        return GalleryLinks::route('gallery.raw', ['photographer' => $photographer, 'gallery' => $album->slug]);
    }

    private function photoPage(string $photographer, Album $album, string $photo): string
    {
        return GalleryLinks::route('gallery.photo', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => $photo]);
    }

    /** Nežinoma ?size reikšmė – originalai. */
    private function zipVariant(Request $request): ZipVariant
    {
        return $request->query('size') === ZipVariant::Web->value ? ZipVariant::Web : ZipVariant::Original;
    }

    /**
     * Svečio įvestas slaptažodis (nuolatinis arba laikinas). Bandymų riba – vienam albumui iš vieno tinklo
     * (GalleryAccess::network()); kol ji pasiekta, atmetamas ir teisingas slaptažodis, kad spėliojimas nesitęstų.
     * Bandymas skaičiuojamas prieš tikrinimą: lygiagrečios užklausos negauna daugiau bandymų nei riba.
     */
    public function unlock(Request $request, string $photographer, string $gallery, GalleryAccess $guests): RedirectResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $back = GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]);
        // Tyčia network() su numatytuoju /64, o ne guestNetwork(): slaptažodžio riba nepriklauso nuo pasirašytų nuorodų nustatymo.
        $limit = 'gallery-password:'.$album->id.'|'.$guests->network((string) $request->ip());
        $attempts = RateLimiter::hit($limit, (int) config('ftdsk.gallery_access.decay_seconds'));

        $maxAttempts = (int) config('ftdsk.gallery_access.max_attempts');

        if ($attempts > $maxAttempts) {
            // Tik pirmas dėl ribos atmestas bandymas: perrinkimas matomas, o žurnalas neužtvindomas.
            if ($attempts === $maxAttempts + 1) {
                Log::warning('access.gallery_password_limit', ['album' => $album->id]);
            }

            throw ValidationException::withMessages(['password' => __('ftdsk.gallery.locked.too_many', [
                'minutes' => LimitWait::minutes($limit),
            ])])->redirectTo($back);
        }

        // Tik iš formos turinio: slaptažodis adrese patektų į serverių žurnalus.
        $password = $request->post('password');

        if (! is_string($password) || ! $guests->unlock($album, $request->session(), $password)) {
            // Kai galiojančio slaptažodžio nėra (atvira, uždaryta, pasibaigęs laikinas), tai ne spėjimas.
            if ($guests->acceptsPassword($album)) {
                Log::warning('access.gallery_password_wrong', ['album' => $album->id]);
            }

            throw ValidationException::withMessages(['password' => __('ftdsk.gallery.locked.wrong')])->redirectTo($back);
        }

        RateLimiter::clear($limit);
        // Naujas sesijos identifikatorius: iš anksto pakištas slapukas negauna įvesto slaptažodžio teisių.
        $request->session()->regenerate(true);

        // Atėjęs iš nuorodos į vieną nuotrauką ar ZIP puslapį grįžta į ten, bet tik jei tai šios galerijos adresas.
        $return = $this->intended($request, $back);
        $request->session()->forget('url.intended');

        // Laikinas slaptažodis duoda tik peržiūrą (D-139): į ZIP puslapį po jo vestume tiesiai į 403.
        // Be užklausos dalies: „?size=web“ yra tas pats ZIP puslapis.
        if (Str::before($return, '?') === GalleryLinks::route('gallery.zip', ['photographer' => $photographer, 'gallery' => $album->slug])
            && ! $guests->of($album, $request->session())->canDownload()) {
            $return = $back;
        }

        return redirect()->to($return);
    }

    /** Puslapis su mygtuku „atsisiųsti į aplanką“ (D-374). Kur RAW nesiūlomi, jo nėra ir su slaptažodžiu. */
    public function raw(Request $request, string $photographer, string $gallery, GalleryAccess $guests, GuestDownloads $taken): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if ($access === GuestAccess::Locked) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        abort_unless($guests->offersRaw($album), 404);

        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        if (($asked = $this->askFirst($request, $album, $photographer, $guests, $taken, $this->rawPage($photographer, $album))) !== null) {
            return $asked;
        }

        $address = ['photographer' => $photographer, 'gallery' => $album->slug];

        return $this->guestPage($album, response()->view('gallery.raw', [
            'album' => $album,
            'download' => RawDownloadScreen::config(
                GalleryLinks::route('gallery.raw.files', $address),
                GalleryLinks::route('gallery.raw.download', $address + ['raw' => '__RAW__']),
            ),
            'back' => GalleryLinks::route('gallery.show', $address),
        ]));
    }

    /**
     * RAW failų sąrašas svečiui (Q-104): tik patikrinti failai (parašas ir SHA-256). Ar RAW apskritai siūlomi,
     * sprendžia GalleryAccess; be teisės atsisiųsti – tas pats atsakymas kaip originalams.
     */
    public function rawFiles(Request $request, string $photographer, string $gallery, GalleryAccess $guests, GuestDownloads $taken): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        abort_unless($guests->offersRaw($album), 404);

        if (($asked = $this->askFirst($request, $album, $photographer, $guests, $taken, $this->rawPage($photographer, $album))) !== null) {
            return $asked;
        }

        $files = $album->rawFiles()->forGuests()->orderBy('original_name')->get();

        // pending – dar netikrinti: kitaip svečias gautų dalį ir manytų, kad tai viskas.
        return $this->noindex(response()->json([
            'files' => $files->map(fn (RawFile $raw) => $raw->listing())->all(),
            'pending' => $album->rawFiles()->downloadable()->whereNull('sha256')->count(),
        ])
            ->header('Cache-Control', 'no-store'));
    }

    /** Vieno RAW pasirašyta nuoroda (D-372): naršyklė iš saugyklos siunčiasi pati, dalimis. */
    public function rawDownload(Request $request, string $photographer, string $gallery, string $raw, OriginalStore $originals, GalleryAccess $guests, GuestDownloads $taken): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);
        $access = $guests->of($album, $request->session());

        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        abort_unless($guests->offersRaw($album), 404);

        if (($asked = $this->askFirst($request, $album, $photographer, $guests, $taken, $this->rawPage($photographer, $album))) !== null) {
            return $asked;
        }

        $found = $album->rawFiles()->forGuests()->whereKey($raw)->firstOrFail();
        $taken->record($album, $request->session(), 'raw', rawFileId: $found->id);

        return $this->noindex(response()->json(['url' => $found->downloadUrl($originals)])->header('Cache-Control', 'no-store'));
    }

    /** Puslapis, į kurį svečias ėjo prieš slaptažodį ar PIN: tik šios galerijos adresas, kitaip – pati galerija ($back). */
    protected function intended(Request $request, string $back): string
    {
        $intended = $request->session()->get('url.intended');

        return is_string($intended) && str_starts_with($intended, $back.'/') ? $intended : $back;
    }

    /**
     * Ko dar reikia paklausti svečio, kuris atsisiųsti gali: pirma PIN, tada el. pašto. Kviečiama po canDownload() ir prieš
     * bet kokią failo paiešką ar nuorodą. $page – puslapis, į kurį svečias grįžta įvedęs PIN; $single ir $web – ką
     * siunčiasi (GalleryAccess::needsPin). Null – failą galima duoti.
     */
    private function askFirst(Request $request, Album $album, string $photographer, GalleryAccess $guests, GuestDownloads $taken, string $page, bool $single = false, bool $web = false): ?BaseResponse
    {
        return $this->askPin($request, $album, $photographer, $guests, $page, $single, $web)
            ?? $this->askName($request, $album, $photographer, $taken);
    }

    /**
     * Atsisiuntimo PIN (P1, P2); ar jo dar reikia, sprendžia GalleryAccess. Scenarijui (JSON) – 403 ir kodas download_pin_required; naršyklei – PIN forma, po
     * kurios svečias grįžta į $page (puslapį, ne patį failą: kitaip liktų žiūrėti į formą). Null – galima.
     */
    private function askPin(Request $request, Album $album, string $photographer, GalleryAccess $guests, string $page, bool $single, bool $web): ?BaseResponse
    {
        if (! $guests->needsPin($album, $request->session(), $single, $web)) {
            return null;
        }

        if (! $request->wantsJson()) {
            $request->session()->put('url.intended', $page);
        }

        return $this->askInstead($request, 'download_pin_required', GalleryLinks::route('gallery.pin', ['photographer' => $photographer, 'gallery' => $album->slug]));
    }

    /**
     * Failo dar neduodame, pirma klausiame: scenarijui – 403 su kodu, naršyklei – nukreipimas į $form. Atsakymas skirtas
     * vienam žmogui ir turi du pavidalus, todėl no-store ir Vary.
     */
    private function askInstead(Request $request, string $error, string $form): BaseResponse
    {
        $response = $request->wantsJson() ? ApiError::json($error, 403) : redirect($form);
        $response->headers->add(['Cache-Control' => 'no-store, private', 'Vary' => 'Accept']);

        return $this->noindex($response);
    }

    /**
     * Galerijoje „el. paštas prieš atsisiuntimą“ (GuestEmailAsk::Download, D-282) failą gauna tik pasisakęs svečias:
     * originalą, web dydį, ZIP ir RAW. Kviečiama po „ar gali atsisiųsti“, kad slaptažodžio ir laikino slaptažodžio
     * atsakymai nepasikeistų. Scenarijui (JSON) – 403 ir kodas download_email_required; naršyklei – atgal į galeriją su
     * sesijos žyma guest_email_required (prašytas kelias su užklausa, ne visas adresas): po adreso įvedimo šablonas gali tęsti. Null – galima.
     */
    private function askName(Request $request, Album $album, string $photographer, GuestDownloads $taken): ?BaseResponse
    {
        if (! $taken->needsName($album, $request->session())) {
            return null;
        }

        if (! $request->wantsJson()) {
            $request->session()->flash('guest_email_required', $request->getRequestUri());
        }

        return $this->askInstead($request, 'download_email_required', GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]));
    }

    /**
     * Svečias negali to, ko prašo (nuotraukos ar ZIP puslapis, originalas ar ZIP dalis). Scenarijui (JSON) – tik 403,
     * be jokios nuorodos. Naršyklei: be slaptažodžio – į galerijos puslapį su slaptažodžio laukeliu, įsimenant
     * puslapį (ne atsisiuntimą), kad po slaptažodžio svečias grįžtų į jį; uždaryta – puslapis „galerija uždaryta“;
     * turintis tik peržiūrą, bet prašantis originalo ar ZIP – 403.
     */
    protected function refuse(Request $request, Album $album, GuestAccess $access, string $photographer): BaseResponse
    {
        if ($request->wantsJson()) {
            abort(403);
        }

        return match ($access) {
            GuestAccess::Locked => $request->routeIs('gallery.photo', 'gallery.zip', 'gallery.raw', 'gallery.sub.photo', 'gallery.sub.zip', 'gallery.sub.raw')
                ? redirect()->guest(GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]))
                : redirect(GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug])),
            GuestAccess::Closed => $this->guestPage($album, response()->view('gallery.closed', ['album' => $album], 403)),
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

    protected function publishedAlbum(string $photographer, string $gallery): Album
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

        // Užblokuota operatoriaus (D-272): visiems galerijos adresams (puslapis, slaptažodis, nuotrauka, originalas, ZIP) –
        // tas pats puslapis be pavadinimo ir be jokio peržiūros adreso. Niekas netrinama.
        if ($album->blocked_at !== null) {
            throw new HttpResponseException($this->noindex(response()->view('gallery.blocked', [], 451)));
        }

        return $album;
    }

    /**
     * @return Collection<int, array{id: string, url: string, thumb: string, view: string, web: bool, bytes: int|null, webBytes: int|null, width: int, height: int, color: string|null, style: string, section: string, seq: int}>
     */
    private function tiles(Album $album, string $photographer, PreviewStore $previews): Collection
    {
        return PhotoOrder::sort($album->visiblePhotos()->with('previews')->get(), $album->sort_mode)
            ->map(fn (Photo $photo) => $this->tile($photo, $album, $photographer, $previews))
            ->values();
    }

    /**
     * Viena miniatiūra (nuotrauka iš Album::visiblePhotos).
     *
     * @return array{id: string, url: string, thumb: string, view: string, web: bool, bytes: int|null, webBytes: int|null, width: int, height: int, color: string|null, style: string, section: string, seq: int}
     */
    private function tile(Photo $photo, Album $album, string $photographer, PreviewStore $previews): array
    {
        return [
            'id' => $photo->id,
            'url' => GalleryLinks::route('gallery.photo', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => $photo->id]),
            'thumb' => $previews->url($photo->variantKey('thumb')),
            'view' => $previews->url($photo->variantKey('view')),
            'web' => $photo->previews->contains('variant', 'web'),
            'bytes' => $photo->bytes,
            'webBytes' => $photo->previews->firstWhere('variant', 'web')?->bytes,
            'width' => (int) $photo->width,
            'height' => (int) $photo->height,
            'color' => $photo->avg_color,
            'style' => $photo->tileStyle(),
            'section' => Sections::of($photo->original_name),
            'seq' => (int) $photo->uploaded_seq,
        ];
    }

    /**
     * Galerijos puslapis (HTML). Kai galerija su slaptažodžiu ar laikinu slaptažodžiu, jo nelaiko nei naršyklė, nei
     * tarpinė talpykla; atviros galerijos antraštės nekeičiamos.
     */
    protected function guestPage(Album $album, BaseResponse $response): BaseResponse
    {
        if (in_array($album->access_mode, [AccessMode::Password, AccessMode::Temporary], true)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $this->noindex($response);
    }

    /**
     * @template T of BaseResponse
     *
     * @param  T  $response
     * @return T
     */
    protected function noindex(BaseResponse $response): BaseResponse
    {
        // Galerijų paieškos sistemoms nerodome (B-02, 0.5): ir antraštė, ir <meta> pačiame puslapyje.
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
