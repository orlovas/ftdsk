<?php

namespace App\Enums;

/**
 * Kaip galeriją atidaro svečiai (albums.access_mode; D-131, D-132). Naujas albumas atidarytas nuorodai (D-137).
 * Ką kiekvienas režimas reiškia konkrečiam svečiui, sprendžia App\Services\GalleryAccess.
 */
enum AccessMode: string
{
    // Mato ir atsisiunčia kiekvienas, turintis nuorodą.
    case Open = 'open';

    // Mato ir atsisiunčia tik įvedęs albums.password_hash slaptažodį.
    case Password = 'password';

    // Niekas nemato: svečias gauna puslapį „galerija uždaryta“.
    case Closed = 'closed';

    // Tik peržiūra su albums.temp_password_hash iki temp_password_expires_at, paskui uždaryta (D-139).
    case Temporary = 'temporary';

    /**
     * Pavadinimas fotografui kabinete (lang/lt/ftdsk.php, „access.mode“).
     */
    public function label(): string
    {
        return __('ftdsk.access.mode.'.$this->value);
    }
}
