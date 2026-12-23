<?php

namespace App\Services;

use App\Enums\AccessMode;
use App\Models\Album;
use App\Models\Photo;
use App\Storage\PreviewStore;
use App\Support\BlockedText;
use App\Support\PhotoOrder;
use App\Support\Sections;
use Illuminate\Support\Collection;

/**
 * Ką rodo fotografo albumo ekranas (app/photos): antraštę, skyrius ir nuotraukų plyteles. Nieko nekeičia; užklausų
 * skaičius nuo nuotraukų skaičiaus nepriklauso.
 */
final class AlbumScreen
{
    public function __construct(private readonly GalleryShare $shares, private readonly PreviewStore $previews) {}

    /**
     * @param  string|null  $requested  skyrius iš adreso: null – visos nuotraukos, '' – be aplanko; nėra tokio – 404
     * @return array<string, mixed>
     */
    public function of(Album $album, ?string $requested): array
    {
        $tiles = $this->tiles($album);
        $sections = $tiles->countBy('section');
        $names = $tiles->pluck('section')->uniqueStrict()->values();
        // Adreso reikšmę Laravel apkarpo, o aplanko varde tarpai gale galimi.
        // Albume be aplankų „be skyriaus“ – tai visos nuotraukos.
        $current = $requested === '' && $names->all() === [''] ? null : $requested;
        abort_unless($current === null || $names->containsStrict($current), 404);

        $share = $this->shares->of($album);
        $open = $album->blocked_at === null;

        return [
            'album' => $album,
            'row' => (int) config('ftdsk.album_screen.row'),
            'rowPhone' => (int) config('ftdsk.album_screen.row_phone'),
            'date' => ($album->shot_on ?? $album->created_at)?->format('Y-m-d'),
            'access' => ($album->access_mode ?? AccessMode::Closed)->label(),
            'status' => $this->status($album, $share['state']),
            'blocked' => BlockedText::owner($album),
            // Svečias neįeis (uždaryta, nepaskelbta, užblokuota ar nėra ko rodyti) – nuorodos „kaip svečias“ nėra.
            'guestUrl' => $open && $album->published_at !== null && $share['message'] !== null && $tiles->isNotEmpty()
                ? $share['url'] : null,
            'uploadUrl' => $open ? route('app.albums.show', ['album' => $album->id]) : null,
            'total' => $tiles->count(),
            // Skyriai rodoma tvarka; „Be skyriaus“ – tik kai yra ir tikrų skyrių.
            'sections' => $names->count() === 1 && $names->first() === '' ? [] : $names->map(fn (string $name) => [
                'name' => $name,
                'count' => $sections->get($name),
                'current' => $name === $current,
            ])->all(),
            'current' => $current,
            'groups' => $tiles->filter(fn (array $tile) => $current === null || $tile['section'] === $current)
                ->groupBy('section')
                ->map(fn (Collection $group, int|string $name) => ['name' => (string) $name, 'tiles' => $group->values()->all()])
                ->values()->all(),
        ];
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
     * @return Collection<int, array{id: string, name: string, section: string, thumb: string, width: int, height: int, style: string}>
     */
    private function tiles(Album $album): Collection
    {
        $photos = PhotoOrder::sort($album->visiblePhotos()->with('previews')->get(), $album->sort_mode);

        return Sections::sort($photos->map(fn (Photo $photo) => [
            'id' => $photo->id,
            'name' => basename($photo->original_name),
            'section' => Sections::of($photo->original_name),
            'thumb' => $this->previews->url($photo->variantKey('thumb')),
            'width' => (int) $photo->width,
            'height' => (int) $photo->height,
            'style' => $photo->tileStyle(),
        ]), $album->section_order ?? []);
    }
}
