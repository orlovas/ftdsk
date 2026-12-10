<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Galerijos nuorodos pagal tai, kur svečias dabar: senu keliu ftd.sk/{vardas}/{galerija} atėjęs lieka seno kelio nuorodose,
 * subdomene <vardas>.ftd.sk atėjęs gauna subdomeno nuorodas (gallery.sub.*, maršrutai – routes/web.php). Vardas – tas pats
 * parametras „photographer“: subdomene jis eina į serverį, o ne į kelią.
 */
final class GalleryLinks
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, array $parameters = []): string
    {
        if (! str_starts_with($name, 'gallery.')) {
            throw new InvalidArgumentException('Not a gallery route: '.$name);
        }

        if (Subdomains::label(request()->getHost()) === null) {
            return route($name, $parameters);
        }

        return route('gallery.sub.'.substr($name, strlen('gallery.')), $parameters);
    }
}
