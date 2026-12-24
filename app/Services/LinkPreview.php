<?php

namespace App\Services;

use App\Enums\AccessMode;
use App\Models\Album;
use App\Storage\PreviewStore;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Galerijos nuorodos kortelė žinutėse (og:*). Kviečiama tik puslapiui, kurį svečias mato: galerijai ar slaptažodžio
 * laukeliui. Kalba – paskyros, ne skaitytojo: kortelę programėlė pasiima viena visiems. Galerija su slaptažodžiu ir
 * jį įvedus duoda tik sulietą paveikslą, nes nuoroda persiunčiama toliau. Kol paveikslas neparuoštas, kortelė be jo.
 * Slaptažodžio laukelio puslapis fotografo vardo nerodo (GalleryAuthorTest), todėl ir kortelėje jo nėra.
 */
final class LinkPreview
{
    public function __construct(private readonly PreviewStore $previews) {}

    /**
     * @param  bool  $passwordForm  puslapis su slaptažodžio laukeliu, ne pati galerija
     * @return array{tags: array<string, string>, card: string}
     */
    public function of(Album $album, string $url, bool $passwordForm = false): array
    {
        $locale = ShareImages::localeOf($album);
        $name = $passwordForm ? '' : (string) $album->account->display_name;

        $tags = array_filter([
            'og:type' => 'website',
            'og:site_name' => (string) __('ftdsk.brand'),
            'og:title' => (string) $album->title,
            'og:description' => $name === '' ? '' : (string) __('ftdsk.gallery.by', ['name' => $name], $locale),
            'og:url' => $url,
        ], fn (string $value) => $value !== '');
        $image = $this->image($album, $locale);

        if ($image !== null) {
            $tags += [
                'og:image' => $image,
                'og:image:width' => (string) config('ftdsk.share_image.width'),
                'og:image:height' => (string) config('ftdsk.share_image.height'),
            ];
        }

        return ['tags' => $tags, 'card' => 'summary_large_image'];
    }

    private function image(Album $album, string $locale): ?string
    {
        $locked = in_array($album->access_mode, [AccessMode::Password, AccessMode::Temporary], true);
        $cover = Album::coversOf(new EloquentCollection([$album]))->get($album->id);

        if ($cover === null) {
            // Atvira galerija dar be nuotraukų – juoda kortelė; su slaptažodžiu – be paveikslo.
            return $locked ? null : asset('img/share/empty-'.$locale.'.png');
        }

        $preview = $cover->previews->firstWhere('variant', $locked ? ShareImages::lockedVariant($locale) : ShareImages::OPEN);

        return $preview === null ? null : $this->previews->url($preview->key);
    }
}
