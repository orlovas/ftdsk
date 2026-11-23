<?php

namespace App\Enums;

/**
 * Kaip galerijos atidaro svečiai (albums.access_mode). Naujas albumas atidarytas nuorodai (D-137).
 * Slaptažodžio ir uždaro režimų dar nėra: jie ateina su PR 4c.
 */
enum AccessMode: string
{
    case Open = 'open';
}
