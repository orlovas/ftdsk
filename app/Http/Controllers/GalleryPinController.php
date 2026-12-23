<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Services\GalleryAccess;
use App\Support\DownloadPinScreen;
use App\Support\GalleryLinks;
use App\Support\LimitWait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
    public function form(Request $request, string $photographer, string $gallery, GalleryAccess $guests, DownloadPinScreen $pins): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);

        if (($answer = $this->withoutForm($request, $album, $photographer, $guests)) !== null) {
            return $answer;
        }

        $address = ['photographer' => $photographer, 'gallery' => $album->slug];
        $back = GalleryLinks::route('gallery.show', $address);
        $wantsZip = Str::before($this->intended($request, $back), '?') === GalleryLinks::route('gallery.zip', $address);

        return $this->guestPage($album, response()->view('gallery.pin', [
            'album' => $album,
            'action' => GalleryLinks::route('gallery.pin.check', $address),
            'back' => $back,
            'web' => $wantsZip ? $pins->webZip($album, $photographer) : null,
        ]));
    }

    /**
     * Bandymas skaičiuojamas prieš tikrinimą, o pasiekus ribą atmetamas ir teisingas PIN – kaip galerijos slaptažodžio
     * (GalleryController::unlock). Klaida nesako, kas negerai: netinkamas formatas ir neteisingas PIN atsako vienodai.
     * Langui (pin.js, Accept: application/json) – tie patys sprendimai ir tas pats skaitiklis, tik 204, 422 ir 429 be nukreipimų.
     */
    public function check(Request $request, string $photographer, string $gallery, GalleryAccess $guests): BaseResponse
    {
        $album = $this->publishedAlbum($photographer, $gallery);

        if (($answer = $this->withoutForm($request, $album, $photographer, $guests)) !== null) {
            return $answer;
        }

        $form = GalleryLinks::route('gallery.pin', ['photographer' => $photographer, 'gallery' => $album->slug]);
        $limit = 'download-pin:'.$album->id.'|'.$guests->network((string) $request->ip(), (int) config('ftdsk.download_pin.ipv6_prefix'));

        $attempts = RateLimiter::hit($limit, (int) config('ftdsk.download_pin.decay_seconds'));
        $maxAttempts = (int) config('ftdsk.download_pin.max_attempts');

        if ($attempts > $maxAttempts) {
            if ($attempts === $maxAttempts + 1) {
                Log::warning('access.gallery_pin_limit', ['album' => $album->id]);
            }

            return $this->rejected($request, $form, 'pin_too_many', (string) __('ftdsk.gallery.pin.too_many', ['minutes' => LimitWait::minutes($limit)]), 429, RateLimiter::availableIn($limit));
        }

        // Tik iš formos turinio: PIN adrese patektų į serverių žurnalus.
        $pin = $request->post('pin');

        if (! is_string($pin) || ! $guests->unlockDownloads($album, $request->session(), $pin)) {
            Log::warning('access.gallery_pin_wrong', ['album' => $album->id]);

            return $this->rejected($request, $form, 'pin_wrong', (string) __('ftdsk.gallery.pin.wrong'), 422);
        }

        RateLimiter::clear($limit);
        // Naujas sesijos id (CSRF žetonas lieka, kad kituose languose veiktų širdelės): iš anksto pakištas slapukas PIN teisių negauna.
        $request->session()->migrate(true);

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

    /** @throws ValidationException naršyklei: atgal į formą su tekstu */
    private function rejected(Request $request, string $form, string $error, string $message, int $status, ?int $retryAfter = null): BaseResponse
    {
        if (! $request->wantsJson()) {
            throw ValidationException::withMessages(['pin' => $message])->redirectTo($form);
        }

        return $this->forScript(response()->json(['error' => $error, 'message' => $message], $status, $retryAfter === null ? [] : ['Retry-After' => $retryAfter]));
    }

    /** Tas pats adresas atsako dviem pavidalais ir vienam žmogui: nei bendros talpyklos, nei sumaišytų atsakymų. */
    private function forScript(BaseResponse $response): BaseResponse
    {
        $response->headers->add(['Cache-Control' => 'no-store, private', 'Vary' => 'Accept']);

        return $this->noindex($response);
    }

    private function onwards(Request $request, Album $album, string $photographer): BaseResponse
    {
        if ($request->wantsJson()) {
            return $this->forScript(response()->noContent());
        }

        $page = $this->intended($request, GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]));
        $request->session()->forget('url.intended');

        return $this->noindex(redirect()->to($page));
    }
}
