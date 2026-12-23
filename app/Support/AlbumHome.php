<?php

namespace App\Support;

use App\Models\Album;

/**
 * Kur veda „albumas“: kai yra paruoštų nuotraukų ir nieko nekeliama – albumo ekranas, kitaip įkėlimo puslapis.
 * Viena taisyklė albumų sąrašui ir „← Į albumą“ nuorodoms.
 */
final class AlbumHome
{
    /** Sąraše skaičiai jau įkelti (Album::withPhotoCounts), kituose puslapiuose jie suskaičiuojami čia. */
    public static function isScreen(Album $album): bool
    {
        if (! array_key_exists('photos_ready', $album->getAttributes())) {
            $album = Album::withPhotoCounts()->findOrFail($album->id);
        }

        return (int) $album->getAttribute('photos_ready') > 0 && (int) $album->getAttribute('photos_uploading') === 0;
    }

    public static function url(Album $album): string
    {
        return route(self::isScreen($album) ? 'app.albums.photos' : 'app.albums.show', ['album' => $album->id]);
    }
}
