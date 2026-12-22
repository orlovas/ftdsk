<?php

namespace App\Support;

use App\Models\Album;
use App\Services\GalleryAccess;
use App\Services\GuestDownloads;
use Illuminate\Contracts\Session\Session;

/**
 * Ko reikia PIN langui (pin.js, docs/favorites.md): kur tikrinti PIN, ar kartu klausti el. pašto ir kurioms nuorodoms PIN dar
 * reikia. Pačią taisyklę žino tik GalleryAccess::needsPin(); šablonas ir scenarijus jos nekartoja.
 */
final class DownloadPinScreen
{
    public function __construct(private readonly GalleryAccess $guests, private readonly GuestDownloads $taken) {}

    /**
     * Kviečiama tik svečiui, kuris atsisiųsti gali. Null – PIN išjungtas. Įvedus PIN, langas puslapyje lieka: fotografui jį
     * pakeitus, serveris vėl atsakys download_pin_required.
     *
     * @return array{url: string, csrf: string, email: bool, needs: array{original: bool, web: bool, zip: bool}}|null
     */
    public function config(Album $album, string $photographer, Session $session): ?array
    {
        if ($album->download_pin_encrypted === null) {
            return null;
        }

        return [
            'url' => GalleryLinks::route('gallery.pin.check', ['photographer' => $photographer, 'gallery' => $album->slug]),
            'csrf' => (string) csrf_token(),
            'email' => $this->taken->needsName($album, $session),
            'needs' => [
                'original' => $this->guests->needsPin($album, $session, single: true, web: false),
                'web' => $this->guests->needsPin($album, $session, single: true, web: true),
                'zip' => $this->guests->needsPin($album, $session, single: false, web: false),
            ],
        ];
    }
}
