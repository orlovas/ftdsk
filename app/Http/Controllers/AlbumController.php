<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\GalleryShare;
use App\Services\Quota;
use App\Storage\PreviewStore;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

class AlbumController extends Controller
{
    public function index(Request $request, Quota $quota, PreviewStore $previews): View
    {
        $account = CurrentDevice::of($request)->account;

        $albums = Album::withPhotoCounts()
            ->where('account_id', $account->id)
            ->whereNull('trashed_at')
            ->orderByDesc('id')
            ->get();

        $limit = $quota->limitBytes($account);
        $used = Number::fileSize($account->bytes_originals, precision: 1);

        return view('app.albums', [
            'account' => $account,
            'albums' => $albums,
            // Tuščias sąrašas, bet ne naujokas: visa tai, ką dar galima atkurti, guli šiukšlinėje.
            'allTrashed' => $albums->isEmpty() && Album::query()->inTrash()->where('account_id', $account->id)->exists(),
            // Albumo id => viršelio miniatiūros adresas arba null (D-123). Albumai – tik šios paskyros.
            'covers' => Album::coversOf($albums)->map(
                fn (?Photo $photo) => $photo === null ? null : $previews->url($photo->variantKey('thumb')),
            ),
            'usage' => $limit === null
                ? __('ftdsk.albums.usage_unlimited', ['used' => $used])
                : __('ftdsk.albums.usage', ['used' => $used, 'limit' => Number::fileSize((int) $quota->shownLimitBytes($account))]),
        ]);
    }

    /**
     * Albumo juodraštis sukuriamas, kai fotografas nutempia aplanką (B-02, PR 2).
     * Pavadinimas – aplanko vardas; jei nutempti pavieniai failai, pavadinimas su data.
     */
    public function store(Request $request, AlbumCreator $creator, GalleryShare $shares): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:'.Album::TITLE_LENGTH],
        ]);

        $title = trim((string) ($validated['title'] ?? ''));

        if ($title === '') {
            $title = __('ftdsk.albums.untitled', ['date' => Carbon::now()->format('Y-m-d')]);
        }

        $album = $creator->createDraft(CurrentDevice::of($request)->account, $title);

        return response()->json([
            'id' => $album->id,
            'title' => $album->title,
            'url' => route('app.albums.show', ['album' => $album->id]),
            // Galerijos adresas žinomas nuo šios akimirkos (D-074).
            'share' => $shares->of($album),
        ], 201);
    }
}
