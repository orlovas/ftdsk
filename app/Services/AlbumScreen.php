<?php

namespace App\Services;

use App\Enums\AccessMode;
use App\Models\Album;
use App\Models\Guest;
use App\Models\Photo;
use App\Storage\PreviewStore;
use App\Support\AccessForm;
use App\Support\BlockedText;
use App\Support\DisplayTime;
use App\Support\MarkedPhotos;
use App\Support\PhotoOrder;
use App\Support\RawLink;
use App\Support\Sections;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ką rodo fotografo albumo ekranas (app/photos): antraštę, skyrius ir nuotraukų plyteles. Nieko nekeičia; užklausų
 * skaičius nuo nuotraukų skaičiaus nepriklauso.
 */
final class AlbumScreen
{
    public function __construct(
        private readonly GalleryShare $shares,
        private readonly PreviewStore $previews,
        private readonly AlbumSections $sections,
        private readonly AccessForm $form,
    ) {}

    /**
     * @param  string|null  $requested  skyrius iš adreso: null – visos nuotraukos, '' – be aplanko; nėra tokio – 404
     * @param  string|null  $guestId  rodyti tik šio albumo svečio pažymėtas; svetimas id – 404
     * @return array<string, mixed>
     */
    public function of(Album $album, ?string $requested, ?string $guestId = null): array
    {
        $guest = $guestId === null ? null : $album->guests()->findOrFail($guestId);
        $tiles = $this->tiles($album);
        $sections = $tiles->countBy('section');
        $names = $tiles->pluck('section')->uniqueStrict()->values();
        // Adreso reikšmę Laravel apkarpo, o aplanko varde tarpai gale galimi.
        // Albume be aplankų „be skyriaus“ – tai visos nuotraukos.
        $current = $requested === '' && $names->all() === [''] ? null : $requested;
        abort_unless($current === null || $names->containsStrict($current), 404);
        // Svečio atranka – per visus skyrius.
        $current = $guest === null ? $current : null;
        $marked = MarkedPhotos::byGuest($album);
        $picked = $guest === null ? null : DB::table('guest_marks')->where('guest_id', $guest->id)->pluck('photo_id')->flip();

        $share = $this->shares->of($album);
        $open = $album->blocked_at === null;
        // Svečias neįeis (uždaryta, nepaskelbta, užblokuota ar nėra ko rodyti) – nei nuorodos „kaip svečias“, nei teksto klientui.
        $enters = $open && $album->published_at !== null && $share['message'] !== null && $tiles->isNotEmpty();

        return [
            'album' => $album,
            'row' => (int) config('ftdsk.album_screen.row'),
            'corner' => (int) config('ftdsk.album_screen.corner'),
            'rowPhone' => (int) config('ftdsk.album_screen.row_phone'),
            'rowMin' => (int) config('ftdsk.album_screen.row_min'),
            'undoSeconds' => (int) config('ftdsk.album_screen.undo_seconds'),
            'rowMax' => (int) config('ftdsk.album_screen.row_max'),
            'noticeSeconds' => (int) config('ftdsk.album_screen.notice_seconds'),
            'date' => $this->date($album),
            'access' => ($album->access_mode ?? AccessMode::Closed)->label(),
            'clientText' => $enters ? $share['message'] : null,
            // Langas „Bendrinti“ (app/_share-window): kas išsaugota dabar. Slaptažodžių reikšmių nėra.
            'shareState' => $share['state'],
            'mayEnter' => $open && $album->published_at !== null && $tiles->isNotEmpty(),
            'mode' => $album->access_mode ?? AccessMode::Closed,
            'hasPassword' => $this->form->hasPassword($album),
            'hasTemporary' => $this->form->hasTemporary($album),
            'accessState' => $this->form->state($album),
            'days' => $this->form->days($album),
            'maxDays' => (int) config('ftdsk.gallery_access.temporary_max_days'),
            'pinDigits' => (int) config('ftdsk.download_pin.digits'),
            'needsEmail' => $share['needs_email'],
            'ask' => __('guests.ask.'.$album->guest_email_ask->value),
            'cover' => $this->cover($album),
            'rawUrl' => RawLink::of($album, $album->account),
            'rawCount' => $album->rawFiles()->downloadable()->count(),
            'status' => $this->status($album, $share['state']),
            'orderModes' => PhotoOrder::MODES,
            'blocked' => BlockedText::owner($album),
            'guestUrl' => $enters ? $share['url'] : null,
            // Kopijuoti adresą galima ir tada, kai svečias dar neįeis (kaip įkėlimo ekrane), bet ne užblokavus ir ne tuščiame albume.
            'shareUrl' => $open && $tiles->isNotEmpty() ? $share['url'] : null,
            'uploadUrl' => $open ? route('app.albums.show', ['album' => $album->id]) : null,
            'total' => $tiles->count(),
            // Skyriai rodoma tvarka; „Be skyriaus“ – tik kai yra ir tikrų skyrių.
            'sections' => $names->count() === 1 && $names->first() === '' ? [] : $names->map(fn (string $name) => [
                'name' => $name,
                'count' => $sections->get($name),
                'current' => $name === $current,
            ])->all(),
            // Kur galima perkelti pažymėtas; „Be skyriaus“ – tik kai yra iš ko išimti.
            'targets' => $this->targets($album, $current),
            'current' => $current,
            'guest' => $guest,
            'picks' => $guest === null ? null : ($marked[$guest->id] ?? ['names' => '', 'count' => 0, 'deleted' => 0]),
            'guests' => $album->guests()->orderBy('created_at')->orderBy('id')->get()->map(fn (Guest $row) => [
                'id' => $row->id,
                'email' => $row->email,
                'count' => $marked[$row->id]['count'] ?? 0,
                'limit' => $row->pick_limit,
                'submitted' => DisplayTime::format($row->submitted_at),
                'current' => $row->id === $guest?->id,
            ])->all(),
            'groups' => $tiles->filter(fn (array $tile) => ($current === null || $tile['section'] === $current)
                && ($picked === null || $picked->has($tile['id'])))
                ->groupBy('section')
                ->map(fn (Collection $group, int|string $name) => ['name' => (string) $name, 'tiles' => $group->values()->all()])
                ->values()->all(),
        ];
    }

    /**
     * Eilutė po pavadinimu nustatymų puslapiuose (layouts/album-form) – ta pati kaip ekrane.
     *
     * @return array{date: string|null, status: string}
     */
    public function head(Album $album): array
    {
        return ['date' => $this->date($album), 'status' => $this->status($album, $this->shares->of($album)['state'])];
    }

    /**
     * Ekrano skaičiai po veiksmo be perkrovimo (trynimas, atkūrimas): skaičiuoja serveris, naršyklė tik įrašo.
     *
     * @return array{total: int, sections: array<string, int>, guests: array<string, array{names: string, count: int, deleted: int}>, cover: array{id: string, name: string, thumb: string}|null}
     */
    public function numbers(Album $album): array
    {
        $photos = $album->visiblePhotos()->get(['id', 'original_name', 'section']);

        return [
            'total' => $photos->count(),
            'sections' => $photos->countBy(fn (Photo $photo) => $photo->sectionName())->all(),
            'guests' => MarkedPhotos::byGuest($album),
            'cover' => $this->cover($album),
        ];
    }

    /**
     * @param  string|null  $current  rodomas skyrius: į jį perkelti nėra ko
     * @return list<string>
     */
    private function targets(Album $album, ?string $current): array
    {
        $names = $this->sections->names($album);

        return $names === [] ? [] : array_values(array_filter([...$names, ''], fn (string $name) => $name !== $current));
    }

    /** @return array{id: string, name: string, thumb: string}|null */
    public function cover(Album $album): ?array
    {
        $photo = Album::coversOf(new EloquentCollection([$album]))->get($album->id);

        return $photo === null ? null
            : ['id' => $photo->id, 'name' => basename($photo->original_name), 'thumb' => $this->previews->url($photo->variantKey('thumb'))];
    }

    private function date(Album $album): ?string
    {
        return ($album->shot_on ?? $album->created_at)?->format('Y-m-d');
    }

    /** Galerijos būsena žodžiais, po jos – kiek nuotraukų dar ruošiama ir kiek neapdorota. */
    private function status(Album $album, string $share): string
    {
        $counts = Album::withPhotoCounts()->findOrFail($album->id);
        $pending = (int) $counts->photos_uploading + (int) $counts->photos_processing;
        $problems = (int) $counts->photos_problem;
        $parts = [$album->blocked_at === null ? $share : __('ftdsk.blocked.label').'.'];

        if ($pending > 0) {
            $parts[] = __('ftdsk.albums.screen.processing', ['count' => $pending]);
        }

        if ($problems > 0) {
            $parts[] = __('ftdsk.albums.problems', ['count' => $problems]);
        }

        return implode(' ', $parts);
    }

    /**
     * Ta pati tvarka kaip galerijoje: pasirinktas rikiavimas, tada skyriai (D-367).
     *
     * @return Collection<int, array{id: string, name: string, section: string, thumb: string, view: string, width: int, height: int, style: string, hearts: int}>
     */
    private function tiles(Album $album): Collection
    {
        $photos = PhotoOrder::sort($album->visiblePhotos()->with('previews')->get(), $album->sort_mode);

        $hearts = MarkedPhotos::hearts($album);

        return Sections::sort($photos->map(fn (Photo $photo) => [
            'id' => $photo->id,
            'name' => basename($photo->original_name),
            'section' => $photo->sectionName(),
            'thumb' => $this->previews->url($photo->variantKey('thumb')),
            'view' => $this->previews->url($photo->variantKey('view')),
            'width' => (int) $photo->width,
            'height' => (int) $photo->height,
            'style' => $photo->tileStyle(),
            'hearts' => $hearts[$photo->id] ?? 0,
        ]), $album->section_order ?? []);
    }
}
