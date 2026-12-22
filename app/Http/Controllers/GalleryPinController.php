<?php

namespace App\Http\Controllers;

use App\Enums\ZipVariant;
use App\Models\Album;
use App\Services\GalleryAccess;
use App\Support\GalleryLinks;
use App\Support\LimitWait;
use App\Zip\ZipOffer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Atsisiuntimo PIN forma svečiui (D-446…D-449). Į ją veda GalleryController::askFirst(); ar PIN teisingas ir ką jis atveria,
 * sprendžia GalleryAccess. Kas atsisiųsti negali ir be PIN (slaptažodis neįvestas, laikinas slaptažodis, uždaryta), formos
 * nemato: jam atsako tas pats refuse() kaip visur.
 */
final class GalleryPinController extends GalleryController
{
    public function form(Request $request, string $photographer, string $gallery, GalleryAccess $guests, ZipOffer $offer): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);

        if (($answer = $this->withoutForm($request, $album, $photographer, $guests)) !== null) {
            return $answer;
        }

        $address = ['photographer' => $photographer, 'gallery' => $album->slug];
        $back = GalleryLinks::route('gallery.show', $address);
        $wantsZip = Str::before($this->intended($request, $back), '?') === GalleryLinks::route('gallery.zip', $address);

        return $this->noindex(response()->view('gallery.pin', [
            'album' => $album,
            'action' => GalleryLinks::route('gallery.pin.check', $address),
            'back' => $back,
            // Be šios nuorodos svečias be PIN nerastų laisvo web dydžio: į jį veda tik originalų ZIP puslapis, o jam reikia PIN.
            'web' => $wantsZip && $album->pin_web_free && $offer->of($album, ZipVariant::Web) !== []
                ? GalleryLinks::route('gallery.zip', $address + ['size' => ZipVariant::Web->value])
                : null,
        ]));
    }

    /**
     * Bandymas skaičiuojamas prieš tikrinimą, o pasiekus ribą atmetamas ir teisingas PIN – kaip galerijos slaptažodžio
     * (GalleryController::unlock). Klaida nesako, kas negerai: netinkamas formatas ir neteisingas PIN atsako vienodai.
     */
    public function check(Request $request, string $photographer, string $gallery, GalleryAccess $guests): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);

        if (($answer = $this->withoutForm($request, $album, $photographer, $guests)) !== null) {
            return $answer;
        }

        $form = GalleryLinks::route('gallery.pin', ['photographer' => $photographer, 'gallery' => $album->slug]);
        $limit = 'download-pin:'.$album->id.'|'.$guests->network((string) $request->ip(), (int) config('ftdsk.download_pin.ipv6_prefix'));

        if (RateLimiter::hit($limit, (int) config('ftdsk.download_pin.decay_seconds')) > (int) config('ftdsk.download_pin.max_attempts')) {
            throw ValidationException::withMessages(['pin' => __('ftdsk.gallery.pin.too_many', ['minutes' => LimitWait::minutes($limit)])])->redirectTo($form);
        }

        // Tik iš formos turinio: PIN adrese patektų į serverių žurnalus.
        $pin = $request->post('pin');

        if (! is_string($pin) || ! $guests->unlockDownloads($album, $request->session(), $pin)) {
            throw ValidationException::withMessages(['pin' => __('ftdsk.gallery.pin.wrong')])->redirectTo($form);
        }

        RateLimiter::clear($limit);
        // Naujas sesijos id (CSRF žetonas lieka, kad kituose languose veiktų širdelės): iš anksto pakištas slapukas PIN teisių negauna.
        $request->session()->migrate();

        return $this->onwards($request, $album, $photographer);
    }

    /** Null – svečiui rodoma forma. */
    private function withoutForm(Request $request, Album $album, string $photographer, GalleryAccess $guests): ?BaseResponse
    {
        $access = $guests->of($album, $request->session());

        if (! $access->canDownload()) {
            return $this->refuse($request, $album, $access, $photographer);
        }

        return $guests->needsPin($album, $request->session(), single: false, web: false)
            ? null
            : $this->onwards($request, $album, $photographer);
    }

    private function onwards(Request $request, Album $album, string $photographer): BaseResponse
    {
        $page = $this->intended($request, GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]));
        $request->session()->forget('url.intended');

        return $this->noindex(redirect()->to($page));
    }
}
