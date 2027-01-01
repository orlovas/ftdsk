<?php

namespace App\Http\Composers;

use App\Enums\Plan;
use App\Http\CurrentDevice;
use App\Models\Album;
use App\Models\Photo;
use App\Storage\PreviewStore;
use App\Support\AlbumHome;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Kabineto viršutinės eilutės (app/_nav) duomenys: paskyros meniu ir albumo ekranuose albumų sąrašas pasirinkimui.
 * Kituose puslapiuose albumai neskaitomi: albumo nustatymų puslapiuose pavadinimas yra nuoroda atgal į albumą
 * (ten, pvz., šiukšlinėje, kitų nuotraukų adresų neturi būti).
 */
class CabinetNav
{
    public function __construct(private readonly Request $request, private readonly PreviewStore $previews) {}

    public function compose(View $view): void
    {
        $device = CurrentDevice::of($this->request);
        $account = $device->account;
        $album = $this->request->route('album');
        $album = $album instanceof Album ? $album : null;

        $view->with([
            'navDevice' => $device,
            'navInitials' => self::initials($account->display_name ?? $account->email ?? ''),
            'navPlus' => $account->effectivePlan() === Plan::Plus,
            // Be el. pašto atsijungęs žmogus prie paskyros nebegrįžtų: prisijungiama tik nuoroda iš laiško.
            'navCanSignOut' => $account->email !== null,
            'navAlbum' => $album,
            'navAlbums' => $album !== null && $this->request->routeIs('app.albums.photos', 'app.albums.show')
                ? $this->albums($device->account_id)
                : [],
        ]);
    }

    /** Iki dviejų žodžių pirmos raidės; el. pašto – tik dalis iki @. */
    public static function initials(string $name): string
    {
        preg_match_all('/(?<![\p{L}\p{N}])[\p{L}\p{N}]/u', explode('@', $name)[0], $found);

        return mb_strtoupper(implode('', array_slice($found[0], 0, 2)));
    }

    /**
     * @return list<array{id: string, title: string, url: string, cover: string|null, state: string}>
     */
    private function albums(string $accountId): array
    {
        $albums = Album::listOf($accountId);
        $covers = Album::coversOf($albums);

        return array_values($albums->map(fn (Album $album): array => [
            'id' => $album->id,
            'title' => $album->title,
            'url' => AlbumHome::url($album),
            'cover' => ($photo = $covers[$album->id]) instanceof Photo ? $this->previews->url($photo->variantKey('thumb')) : null,
            'state' => implode(' · ', array_filter([
                $album->state()?->label(),
                $album->published_at === null ? null : (string) __('ftdsk.albums.published'),
                $album->blocked_at === null ? null : (string) __('ftdsk.blocked.label'),
            ])),
        ])->all());
    }
}
