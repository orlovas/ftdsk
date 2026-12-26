<?php

namespace App\Http\Controllers;

use App\Exceptions\QuotaExceeded;
use App\Models\Album;
use App\Models\Photo;
use App\Models\RawFile;
use App\Services\GalleryAccess;
use App\Services\Quota;
use App\Services\RawIntake;
use App\Services\RawTransitions;
use App\Storage\OriginalStore;
use App\Support\DisplayTime;
use App\Support\GalleryLinks;
use App\Support\Limits;
use App\Support\RawDownloadScreen;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

/**
 * Galerijos RAW sąrašas fotografui: kas įkelta, kas atmesta, trynimas į šiukšlinę ir atkūrimas (Q-102). Savininką
 * tikrina EnsureAlbumOwner. Būsenas keičia tik RawTransitions.
 */
class RawFilesController extends Controller
{
    public function show(Album $album, Quota $quota, GalleryAccess $guests): View
    {
        $limit = Limits::for($album->account)->rawQuotaBytes();
        // Pasibaigus ftdsk+ puslapis lieka, kol yra ką matyti ar atkurti.
        abort_if($limit === 0 && ! $album->rawFiles()->whereNull('purged_at')->exists(), 404);

        $trash = $album->rawFiles()->inTrash()->orderBy('original_name')->get();

        return view('app.raw', [
            'album' => $album,
            // D-354: pasibaigus ftdsk+ – kada ištrinsim; grįžus datos nebėra.
            'eraseAfter' => $album->account->raw_erase_after?->copy()->utc()->format('Y-m-d'),
            'download' => $album->rawFiles()->downloadable()->exists() ? RawDownloadScreen::config(
                route('app.albums.raw.files', ['album' => $album->id]),
                route('app.albums.raw.download', ['album' => $album->id, 'raw' => '__RAW__']),
            ) : null,
            // Jungiklį mato tik ftdsk+; nuorodą svečiams – kai galerija RAW iš tikrųjų siūlo.
            'guests' => $limit === 0 ? null : [
                'allowed' => $album->raw_for_guests,
                'url' => $this->guestUrl($album, $guests),
            ],
            // Įkelti gali tik ftdsk+ ir tik į neužblokuotą galeriją.
            'upload' => $limit === 0 || $album->blocked_at !== null ? null : $this->uploadConfig($album),
            'usage' => $limit === 0 ? null : $this->usage($quota->rawUsedBytes($album->account), $limit),
            'files' => $album->rawFiles()->whereNull('deleted_at')->orderBy('original_name')->get()
                ->map(fn (RawFile $raw) => $this->row($raw) + [
                    'ready' => $raw->uploaded_at !== null,
                    'status' => __('ftdsk.status.'.($raw->uploaded_at === null ? 'uploading' : 'ready')),
                ]),
            'trash' => $trash->map(fn (RawFile $raw) => $this->row($raw) + [
                'until' => DisplayTime::trashUntil($raw->deleted_at),
            ]),
            // Neįkelti: naršyklė jau galėjo pasakyti „įkelta“, todėl čia juos būtina parodyti.
            'refused' => $this->notArrived($album),
        ]);
    }

    public function destroy(Request $request, Album $album, RawTransitions $transitions): RedirectResponse
    {
        // Tik įkelti: nebaigto įkėlimo šiukšlinėje nebūtų iš ko atkurti (jį po termino nutraukia SweepUploads).
        $picked = $this->ids($request, ['confirm' => ['accepted']]);
        $ids = array_values($album->rawFiles()->whereNotNull('uploaded_at')->whereKey($picked)->get()
            ->map(fn (RawFile $raw): string => $raw->id)->all());

        if ($ids === []) {
            throw ValidationException::withMessages(['raw' => __('ftdsk.raw.none_selected')]);
        }

        return redirect()->route('app.albums.raw', ['album' => $album->id])->with('raw_deleted', $transitions->delete($album, $ids));
    }

    public function restore(Request $request, Album $album, RawTransitions $transitions): RedirectResponse
    {
        $ids = $this->ids($request);
        $back = redirect()->route('app.albums.raw', ['album' => $album->id]);

        try {
            return $back->with('raw_restored', $transitions->restore($album, $ids));
        } catch (QuotaExceeded) {
            return $back->withErrors(['raw' => __('ftdsk.raw.no_space')]);
        }
    }

    /** Ką atsisiųs naršyklė (D-371): visi įkelti galerijos RAW. Veikia ir ftdsk+ pasibaigus, kol failai laikomi. */
    public function files(Album $album): JsonResponse
    {
        $files = $album->rawFiles()->downloadable()->orderBy('original_name')->get();

        return response()->json(['files' => $files->map(fn (RawFile $raw) => $raw->listing())->all()])
            ->header('Cache-Control', 'no-store');
    }

    public function download(Album $album, string $raw, OriginalStore $originals): JsonResponse
    {
        $found = $album->rawFiles()->downloadable()->whereKey($raw)->firstOrFail();

        return response()->json(['url' => $found->downloadUrl($originals)])->header('Cache-Control', 'no-store');
    }

    /** Ar svečiai gali atsisiųsti šios galerijos RAW (D-374); įjungti gali tik ftdsk+, išjungti – visada. */
    public function guests(Request $request, Album $album): RedirectResponse
    {
        abort_if($request->boolean('raw_for_guests') && Limits::for($album->account)->rawQuotaBytes() === 0, 404);

        $album->forceFill(['raw_for_guests' => $request->boolean('raw_for_guests')])->save();

        return redirect()->route('app.albums.raw', ['album' => $album->id])->with('raw_guests_saved', true);
    }

    /**
     * Vardai, kurie per pastarąsias trash.days dienų taip ir nepasiekė saugyklos ar buvo atmesti.
     *
     * @return Collection<int, string>
     */
    private function notArrived(Album $album): Collection
    {
        $live = $album->rawFiles()->whereNull('deleted_at')->pluck('original_name');

        return $album->rawFiles()->whereNull('uploaded_at')->whereNull('purged_at')
            ->where('deleted_at', '>', Photo::trashTermEnd())
            ->orderBy('original_name')->pluck('original_name')->unique()->diff($live)->values();
    }

    /**
     * @return array{text: string, percent: int}
     */
    private function usage(int $used, int $limit): array
    {
        return [
            'text' => __('ftdsk.raw.usage', ['used' => Number::fileSize($used, precision: 1), 'limit' => Number::fileSize($limit, precision: 1)]),
            // Kad ir kiek mažai užimta, juosta neatrodo tuščia.
            'percent' => $used === 0 ? 0 : max(1, min(100, intdiv(100 * $used, $limit))),
        ];
    }

    private function guestUrl(Album $album, GalleryAccess $guests): ?string
    {
        $photographer = $album->account->slug;

        if ($photographer === null || $album->published_at === null || ! $guests->offersRaw($album)) {
            return null;
        }

        // Kaip kitos nuorodos klientams (D-318): subdomenas, kai jis įjungtas.
        return GalleryLinks::shared($photographer, $album->slug).'/raw';
    }

    /**
     * Viskas, ko reikia public/js/raw.js: jokių tekstų ar skaičių pačiame scenarijuje.
     *
     * @return array<string, mixed>
     */
    private function uploadConfig(Album $album): array
    {
        $route = fn (string $name, array $extra = []): string => route($name, ['album' => $album->id] + $extra);

        return [
            'csrf' => csrf_token(),
            'locale' => app()->getLocale(),
            'urls' => [
                'plan' => $route('app.albums.raw.plan'),
                'open' => $route('app.albums.raw.open'),
                'uploaded' => $route('app.albums.raw.uploaded', ['raw' => '__RAW__']),
            ],
            'limits' => [
                'extensions' => config('ftdsk.raw.extensions'),
                'sidecarExtensions' => config('ftdsk.raw.sidecar_extensions'),
                'fileBytes' => (int) config('ftdsk.raw.file_bytes'),
                'batchSize' => (int) config('ftdsk.raw.batch_size'),
                // Trumpesnis nei stulpelis (512): jame dar turi tilpti numeris.
                'nameLength' => RawIntake::NAME_LENGTH,
                'maxFiles' => (int) config('ftdsk.upload.max_plan_files'),
                'parallel' => (int) config('ftdsk.raw.parallel'),
                'retryDelaysSeconds' => config('ftdsk.upload.retry_delays_seconds'),
                'urlReuseMarginMinutes' => (int) config('ftdsk.upload.url_reuse_margin_minutes'),
                'urlTrustSeconds' => (int) config('ftdsk.raw.url_trust_seconds'),
            ],
            'texts' => __('ftdsk.raw.upload'),
        ];
    }

    /**
     * @param  array<string, list<string>>  $rules
     * @return list<string>
     */
    private function ids(Request $request, array $rules = []): array
    {
        $none = __('ftdsk.raw.none_selected');

        $valid = $request->validate(
            $rules + [
                'raw' => ['required', 'array', 'max:'.(int) config('ftdsk.upload.max_plan_files')],
                'raw.*' => ['string', 'ulid'],
            ],
            ['raw.required' => $none, 'raw.*' => $none, 'confirm.*' => __('ftdsk.raw.not_confirmed')],
        );

        return array_values($valid['raw']);
    }

    /**
     * @return array{id: string, name: string, size: string}
     */
    private function row(RawFile $raw): array
    {
        return ['id' => $raw->id, 'name' => $raw->original_name, 'size' => (string) Number::fileSize($raw->bytes ?? $raw->bytes_declared, precision: 1)];
    }
}
