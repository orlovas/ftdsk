<?php

namespace App\Support;

use App\Enums\ZipVariant;
use App\Models\Album;
use App\Services\GalleryAccess;
use App\Services\GuestDownloads;
use App\Zip\ZipOffer;
use Illuminate\Contracts\Session\Session;

/**
 * Ko reikia PIN langui (pin.js, docs/favorites.md): kur tikrinti PIN, ar kartu klausti el. pašto ir kurioms nuorodoms PIN dar
 * reikia. Pačią taisyklę žino tik GalleryAccess::needsPin(); šablonas ir scenarijus jos nekartoja.
 */
final class DownloadPinScreen
{
    public function __construct(private readonly GalleryAccess $guests, private readonly GuestDownloads $taken, private readonly ZipOffer $offer) {}

    /**
     * Kviečiama tik svečiui, kuris atsisiųsti gali. Null – PIN išjungtas. Įvedus PIN, langas puslapyje lieka: fotografui jį
     * pakeitus, serveris vėl atsakys download_pin_required. $gallery – galerijos puslapis: tik jame yra ZIP.
     *
     * @return array{url: string, email: bool, web_zip: ?string, needs: array{original: bool, web: bool, zip: bool}}|null
     */
    public function config(Album $album, string $photographer, Session $session, bool $gallery): ?array
    {
        if ($album->download_pin_encrypted === null) {
            return null;
        }

        $needsZip = $this->guests->needsPin($album, $session, single: false, web: false);

        return [
            'url' => GalleryLinks::route('gallery.pin.check', ['photographer' => $photographer, 'gallery' => $album->slug]),
            'email' => $this->taken->needsName($album, $session),
            'web_zip' => $gallery && $needsZip ? $this->webZip($album, $photographer) : null,
            'needs' => [
                'original' => $this->guests->needsPin($album, $session, single: true, web: false),
                'web' => $this->guests->needsPin($album, $session, single: true, web: true),
                'zip' => $needsZip,
            ],
        ];
    }

    /**
     * Laisvas web dydžio ZIP, kai originalams reikia PIN. Be šios nuorodos svečias be PIN jo nerastų: galerijoje yra tik
     * originalų ZIP. Rodo ir langas, ir PIN puslapis.
     */
    public function webZip(Album $album, string $photographer): ?string
    {
        return $album->pin_web_free && $this->offer->of($album, ZipVariant::Web) !== []
            ? GalleryLinks::route('gallery.zip', ['photographer' => $photographer, 'gallery' => $album->slug, 'size' => ZipVariant::Web->value])
            : null;
    }
}
