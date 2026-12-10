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
     * Adresas, kurį fotografas siunčia klientui ir kuris eina į laiškus (D-318): subdomenas, kai nuorodos į subdomenus
     * įjungtos ir vardą SlugPolicy priima; kitaip senas kelias. Adresas – iš APP_URL, ne iš užklausos serverio vardo.
     */
    public static function shared(string $photographer, string $gallery): string
    {
        if (Subdomains::linksEnabled() && Subdomains::eligible($photographer)) {
            return Subdomains::url($photographer, $gallery);
        }

        return rtrim((string) config('app.url'), '/').route('gallery.show', ['photographer' => $photographer, 'gallery' => $gallery], false);
    }

    /**
     * Dabartinio galerijos puslapio viešas adresas pranešimo formai (D-273): pagal tai, kuriuo adresu svečias atėjo.
     */
    public static function current(): string
    {
        $label = Subdomains::label(request()->getHost());

        return $label === null
            ? rtrim((string) config('app.url'), '/').'/'.request()->path()
            : Subdomains::url($label, request()->path());
    }

    /**
     * Pranešimo apie turinį forma (D-273): visada pagrindiniame adrese (APP_URL), nes subdomene yra tik galerija
     * (Subdomains::guard); $url – galerijos adresas, apie kurį pranešama.
     */
    public static function report(string $url): string
    {
        return rtrim((string) config('app.url'), '/').route('report', ['url' => $url], false);
    }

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
