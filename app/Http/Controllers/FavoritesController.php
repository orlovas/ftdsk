<?php

namespace App\Http\Controllers;

use App\Exceptions\GuestListRefused;
use App\Http\Api\ApiError;
use App\Models\Account;
use App\Models\Album;
use App\Models\Guest;
use App\Services\GalleryAccess;
use App\Services\GuestMarks;
use App\Services\GuestSessions;
use App\Support\AccountEmail;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * Svečio širdelės (D-282, F1, F4; docs/favorites.md), tik JSON. Kuri galerija paskelbta ir neužblokuota, sprendžia
 * GalleryController; ar joje galima žymėti – GalleryAccess; kas yra svečias – tik GuestSessions.
 */
final class FavoritesController extends GalleryController
{
    public function __construct(
        private readonly GalleryAccess $access,
        private readonly GuestSessions $sessions,
        private readonly GuestMarks $marks,
    ) {}

    public function favorites(Request $request, string $photographer, string $gallery): JsonResponse
    {
        $album = $this->markedAlbum($request, $photographer, $gallery);

        return $this->state($album, $this->sessions->current($album, $request->session()));
    }

    public function identify(Request $request, string $photographer, string $gallery): JsonResponse
    {
        $album = $this->markedAlbum($request, $photographer, $gallery);
        $input = ['email' => Account::normalizeEmail($request->post('email'))];

        if (Validator::make($input, ['email' => AccountEmail::rules()])->fails()) {
            throw new ApiError('invalid_email', 422);
        }

        // Nauji adresai – su atskira valandos riba: kitaip vienas tinklas per pusvalandį užimtų visas galerijos vietas.
        if (! $album->guests()->where('email', $input['email'])->exists() && ! RateLimiter::attempt(
            'guest-new:'.$album->id.':'.$this->access->guestNetwork($request),
            (int) config('ftdsk.rate_limits.new_guests_per_hour'),
            fn (): bool => true,
            3600,
        )) {
            throw new ApiError('rate_limited', 429);
        }

        $guest = $this->sessions->identify($album, $request->session(), $input['email'])
            ?? throw new ApiError('guests_full', 403);
        // Naujas sesijos id (CSRF žetonas lieka): iki prisistatymo žinotas id svečio sąrašo neatvers.
        $request->session()->migrate(true);

        return $this->state($album, $guest);
    }

    public function mark(Request $request, string $photographer, string $gallery, string $photo): JsonResponse
    {
        $album = $this->markedAlbum($request, $photographer, $gallery);
        $guest = $this->guest($request, $album);
        // Tik tai, ką svečias mato puslapyje: kitos galerijos, ištrinta ar dar neapdorota – 404.
        abort_unless($this->onList(fn () => $this->marks->mark($guest, $photo)), 404);

        return $this->marked($guest, true);
    }

    public function unmark(Request $request, string $photographer, string $gallery, string $photo): JsonResponse
    {
        $guest = $this->guest($request, $this->markedAlbum($request, $photographer, $gallery));

        $this->onList(fn () => $this->marks->unmark($guest, $photo));

        return $this->marked($guest, false);
    }

    public function submit(Request $request, string $photographer, string $gallery): JsonResponse
    {
        $album = $this->markedAlbum($request, $photographer, $gallery);
        $guest = $this->guest($request, $album);

        $this->onList(fn () => $this->marks->submit($guest));

        return $this->state($album, $guest->refresh());
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function onList(Closure $change): mixed
    {
        try {
            return $change();
        } catch (GuestListRefused $refused) {
            throw new ApiError($refused->reason, $refused->reason === 'nothing_marked' ? 422 : 409);
        }
    }

    private function markedAlbum(Request $request, string $photographer, string $gallery): Album
    {
        $album = $this->publishedAlbum($photographer, $gallery);

        if (! $this->access->acceptsMarks($album, $this->access->of($album, $request->session()))) {
            throw new ApiError('favorites_unavailable', 403);
        }

        return $album;
    }

    private function guest(Request $request, Album $album): Guest
    {
        return $this->sessions->current($album, $request->session()) ?? throw new ApiError('email_required', 403);
    }

    private function marked(Guest $guest, bool $marked): JsonResponse
    {
        return $this->json(['marked' => $marked, 'count' => $this->marks->count($guest), 'limit' => $guest->pick_limit]);
    }

    private function state(Album $album, ?Guest $guest): JsonResponse
    {
        return $this->json([
            'guest' => $guest === null ? null : ['email' => $guest->email],
            'ask' => $album->guest_email_ask->value,
            'marks' => $guest === null ? [] : $this->marks->ids($guest),
            'list' => $guest?->pick_limit === null ? null : [
                'limit' => $guest->pick_limit,
                'count' => $this->marks->count($guest),
                'instruction' => $guest->instruction,
                'submitted' => $guest->submitted_at !== null,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): JsonResponse
    {
        return $this->noindex(response()->json($data)->header('Cache-Control', 'no-store, private'));
    }
}
