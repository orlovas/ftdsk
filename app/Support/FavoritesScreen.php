<?php

namespace App\Support;

use App\Models\Album;

/**
 * Viskas, ko reikia galerijos scenarijui širdelėms (docs/favorites.md): adresai, CSRF žetonas ir kada klausti adreso.
 */
final class FavoritesScreen
{
    /**
     * @return array{demo?: true, ask: string, csrf: string, urls: array<string, string>}
     */
    public static function config(Album $album, string $photographer): array
    {
        $address = ['photographer' => $photographer, 'gallery' => $album->slug];
        // Vietoje „{photo}“ scenarijus įrašo nuotraukos id (26 ženklai – toks maršruto šablonas).
        $placeholder = str_repeat('0', 26);

        $demoAccount = config('ftdsk.landing.demo_account');
        // Pavyzdinėje galerijoje širdelės lieka tik puslapyje (favorites.js): lankytojo adreso neklausiama.
        $demo = $demoAccount !== null && $album->account->slug === $demoAccount ? ['demo' => true] : [];

        return $demo + [
            'ask' => $album->guest_email_ask->value,
            'csrf' => (string) csrf_token(),
            'urls' => [
                'state' => GalleryLinks::route('gallery.favorites', $address),
                'guest' => GalleryLinks::route('gallery.favorites.guest', $address),
                'submit' => GalleryLinks::route('gallery.favorites.submit', $address),
                'mark' => str_replace($placeholder, '{photo}', GalleryLinks::route('gallery.favorites.mark', $address + ['photo' => $placeholder])),
            ],
        ];
    }
}
