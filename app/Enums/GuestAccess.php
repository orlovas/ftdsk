<?php

namespace App\Enums;

/**
 * Ką konkretus svečias gali su paskelbta galerija šią akimirką (App\Services\GalleryAccess).
 * Peržiūra ir atsisiuntimas – skirtingi leidimai: laikinas slaptažodis duoda tik peržiūrą (D-139).
 */
enum GuestAccess
{
    // Galerija uždaryta (režimas „closed“ arba laikinas slaptažodis baigė galioti).
    case Closed;

    // Reikia slaptažodžio; kol jo nėra, neatiduodamas nė vienas peržiūros adresas (D-140), išskyrus sulietą og:image (LinkPreview).
    case Locked;

    // Tik peržiūra: originalo nuoroda neišduodama.
    case View;

    // Peržiūra ir originalų atsisiuntimas.
    case Download;

    public function canView(): bool
    {
        return $this === self::View || $this === self::Download;
    }

    public function canDownload(): bool
    {
        return $this === self::Download;
    }
}
