<?php

namespace App\Http\Controllers;

use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Models\Photo;
use App\Services\ManualOrder;
use App\Storage\PreviewStore;
use App\Support\PhotoOrder;
use App\Support\Sections;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fotografo ekranas: kokia tvarka svečias mato nuotraukas ir skyrius (D-367). Savininką tikrina EnsureAlbumOwner.
 * Rankinę vietą įrašo ManualOrder.
 */
class AlbumOrderController extends Controller
{
    public function edit(Album $album, PreviewStore $previews): View
    {
        $tiles = $this->displayed($album, with: 'previews')->map(fn (array $item) => [
            'id' => $item['photo']->id,
            'section' => $item['section'],
            'thumb' => $previews->url($item['photo']->variantKey('thumb')),
            'width' => (int) $item['photo']->width,
            'height' => (int) $item['photo']->height,
            'style' => $item['photo']->tileStyle(),
        ]);

        return view('app.order', [
            'album' => $album,
            'modes' => PhotoOrder::MODES,
            'tiles' => $tiles,
            'sections' => $this->names($tiles),
        ]);
    }

    public function update(Request $request, Album $album): RedirectResponse|JsonResponse
    {
        $invalid = __('ftdsk.albums.order.invalid');
        $data = $request->validate(['mode' => ['required', 'string', Rule::in(PhotoOrder::MODES)]], ['mode.*' => $invalid]);

        $album->sort_mode = $data['mode'];
        $album->save();

        return $this->saved($request, $album);
    }

    /**
     * Pažymėtos nuotraukos perkeliamos į pradžią, pabaigą arba prieš nurodytą („before“, tempimui pele). Tvarka
     * tampa rankine. Skyriaus nuotrauka nekeičia: pradžia ir pabaiga galioja jos skyriuje.
     */
    public function photos(Request $request, Album $album, ManualOrder $manual): RedirectResponse|JsonResponse
    {
        $invalid = __('ftdsk.albums.order.pick');
        $data = $request->validate([
            'photos' => ['required', 'array'],
            'photos.*' => ['string', 'ulid', 'distinct'],
            'to' => ['required', Rule::in(['start', 'end', 'before'])],
            'before' => ['required_if:to,before', 'nullable', 'string', 'ulid'],
        ], ['photos.*' => $invalid, 'photos.*.*' => $invalid, 'to.*' => $invalid, 'before.*' => $invalid]);

        DB::transaction(function () use ($album, $data, $invalid, $manual): void {
            $current = $this->displayed($album, pending: true)->map(fn (array $item) => $item['photo']->id);
            $picked = fn (string $id): bool => in_array($id, $data['photos'], true);
            $moved = $current->filter($picked)->values();
            $rest = $current->reject($picked)->values();

            $at = match ($data['to']) {
                'start' => 0,
                'end' => $rest->count(),
                default => $rest->search($data['before'] ?? null),
            };

            if ($moved->isEmpty() || $at === false) {
                throw ValidationException::withMessages(['photos' => $invalid]);
            }

            $order = $rest->slice(0, $at)->concat($moved)->concat($rest->slice($at))->values();

            $manual->save($album, $order);
        });
        // ManualOrder rašo užklausa, ne per šį modelį.
        $album->refresh();

        return $this->saved($request, $album);
    }

    /**
     * Skyrius pakeliamas arba nuleidžiamas per vieną vietą.
     */
    public function sections(Request $request, Album $album): RedirectResponse|JsonResponse
    {
        $names = $this->names($this->displayed($album));
        $invalid = __('ftdsk.albums.order.invalid');
        $data = $request->validate([
            'section' => ['required', 'string', Rule::in($names)],
            'direction' => ['required', Rule::in(['up', 'down'])],
        ], ['section.*' => $invalid, 'direction.*' => $invalid]);

        $from = (int) array_search($data['section'], $names, true);
        $to = max(0, min(count($names) - 1, $from + ($data['direction'] === 'up' ? -1 : 1)));
        [$names[$from], $names[$to]] = [$names[$to], $names[$from]];

        $album->section_order = array_values($names);
        $album->save();

        return $this->saved($request, $album);
    }

    /**
     * Matomos nuotraukos tokia tvarka, kokia jas mato svečias.
     *
     * @param  bool  $pending  kartu su dar neparuoštomis, kurios jau turi vietą (apdorojama pakeista nuotrauka):
     *                         perrašant vietas jos neturi likti su senu numeriu
     * @return Collection<int, array{photo: Photo, section: string}>
     */
    private function displayed(Album $album, ?string $with = null, bool $pending = false): Collection
    {
        $query = $pending
            ? $album->photos()->whereNull('deleted_at')->where(fn (Builder $photos) => $photos
                ->whereNotNull('position')->orWhere('status', PhotoStatus::Ready))
            : $album->visiblePhotos();
        $photos = $query->with($with === null ? [] : [$with])->get();
        $items = PhotoOrder::sort($photos, $album->sort_mode)
            ->map(fn (Photo $photo) => ['photo' => $photo, 'section' => Sections::of($photo->original_name)]);

        return Sections::sort($items, $album->section_order ?? []);
    }

    /**
     * @template T of array{section: string}
     *
     * @param  Collection<int, T>  $items
     * @return list<string> skyriai rodoma tvarka
     */
    private function names(Collection $items): array
    {
        return array_values($items->map(fn (array $item) => $item['section'])
            ->uniqueStrict()
            ->reject(fn (string $name) => $name === '')
            ->all());
    }

    /** Forma be JS grįžta į tvarkos puslapį; albumo ekranas (JSON) sužino, kokia tvarka dabar. */
    private function saved(Request $request, Album $album): RedirectResponse|JsonResponse
    {
        return $request->wantsJson()
            ? response()->json(['mode' => $album->sort_mode])
            : redirect()->route('app.albums.order', ['album' => $album->id])->with('order_saved', true);
    }
}
