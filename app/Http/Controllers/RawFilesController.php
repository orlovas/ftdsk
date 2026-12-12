<?php

namespace App\Http\Controllers;

use App\Exceptions\QuotaExceeded;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\Quota;
use App\Services\RawTransitions;
use App\Support\DisplayTime;
use App\Support\Limits;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;

/**
 * Galerijos RAW sąrašas fotografui: kas įkelta, kas atmesta, trynimas į šiukšlinę ir atkūrimas (Q-102). Savininką
 * tikrina EnsureAlbumOwner. Būsenas keičia tik RawTransitions.
 */
class RawFilesController extends Controller
{
    public function show(Album $album, Quota $quota): View
    {
        $limit = Limits::for($album->account)->rawQuotaBytes();
        // Pasibaigus ftdsk+ puslapis lieka, kol yra ką matyti ar atkurti.
        abort_if($limit === 0 && ! $album->rawFiles()->whereNull('purged_at')->exists(), 404);

        $days = (int) config('ftdsk.trash.days');
        $trash = $album->rawFiles()->inTrash()->orderBy('original_name')->get();

        return view('app.raw', [
            'album' => $album,
            'usage' => $limit === 0 ? null : __('ftdsk.raw.usage', [
                'used' => Number::fileSize($quota->rawUsedBytes($album->account), precision: 1),
                'limit' => Number::fileSize($limit, precision: 1),
            ]),
            'files' => $album->rawFiles()->whereNull('deleted_at')->orderBy('original_name')->get()
                ->map(fn (RawFile $raw) => $this->row($raw) + [
                    'status' => __('ftdsk.status.'.($raw->uploaded_at === null ? 'uploading' : 'ready')),
                ]),
            'trash' => $trash->map(fn (RawFile $raw) => $this->row($raw) + [
                'until' => DisplayTime::format($raw->deleted_at?->copy()->addDays($days)),
            ]),
            // Atmesti dėl turinio: naršyklė jau buvo pasakiusi „įkelta“, todėl čia juos būtina parodyti.
            'refused' => $album->rawFiles()->whereNull('uploaded_at')->whereNotNull('sha256')
                ->where('deleted_at', '>', now()->subDays($days))->orderBy('original_name')->pluck('original_name'),
        ]);
    }

    public function destroy(Request $request, Album $album, RawTransitions $transitions): RedirectResponse
    {
        $ids = $this->ids($request, ['confirm' => ['accepted']]);

        return redirect()->route('app.albums.raw', ['album' => $album->id])->with('raw_deleted', $transitions->delete($album, $ids));
    }

    public function restore(Request $request, Album $album, RawTransitions $transitions): RedirectResponse
    {
        $ids = $this->ids($request);
        $back = redirect()->route('app.albums.raw', ['album' => $album->id]);

        try {
            return $back->with('raw_restored', $transitions->restore($album, $ids));
        } catch (QuotaExceeded) {
            return $back->withErrors(['raw' => __('ftdsk.albums.trash.no_space')]);
        }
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
