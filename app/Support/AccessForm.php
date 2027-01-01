<?php

namespace App\Support;

use App\Enums\AccessMode;
use App\Models\Album;
use App\Services\GalleryAccess;

/**
 * Ką prieigos forma rodo apie išsaugotą režimą – prieigos puslapyje ir lange „Bendrinti“. Slaptažodis saugomas tik
 * maiša, todėl jo reikšmės čia nėra. Nieko nekeičia.
 */
final class AccessForm
{
    public function __construct(private readonly GalleryAccess $access) {}

    public function hasPassword(Album $album): bool
    {
        return ($album->password_hash ?? '') !== '';
    }

    public function hasTemporary(Album $album): bool
    {
        return ($album->temp_password_hash ?? '') !== '';
    }

    /**
     * Ką svečias mato dabar, jei tai ne vien iš režimo pavadinimo aišku (sprendžia GalleryAccess). Null – nėra ko pridėti.
     */
    public function state(Album $album): ?string
    {
        $opens = $this->access->acceptsPassword($album);

        return match ($album->access_mode) {
            AccessMode::Password => $opens ? null : (string) __('ftdsk.access.state.no_password'),
            AccessMode::Temporary => $opens && $album->temp_password_expires_at !== null
                ? (string) __('ftdsk.access.state.valid_until', ['date' => DisplayTime::format($album->temp_password_expires_at)])
                : (string) __('ftdsk.access.state.expired'),
            default => null,
        };
    }

    /**
     * Kiek dienų siūlyti formoje. Galiojantis laikinas slaptažodis – likusios dienos (suapvalinus į viršų), kad
     * išsaugojus tą pačią formą terminas nesutrumpėtų; kitaip – numatytas skaičius (D-139).
     */
    public function days(Album $album): int
    {
        $limits = (array) config('ftdsk.gallery_access');
        $expires = $album->temp_password_expires_at;

        if ($album->access_mode !== AccessMode::Temporary || $expires === null || ! $this->access->acceptsPassword($album)) {
            return (int) $limits['temporary_default_days'];
        }

        return min((int) $limits['temporary_max_days'], max(1, (int) ceil(now()->diffInSeconds($expires, true) / 86400)));
    }
}
