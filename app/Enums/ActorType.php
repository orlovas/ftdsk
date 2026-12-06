<?php

namespace App\Enums;

/**
 * Kas atliko veiksmą žurnale action_log (D-205).
 */
enum ActorType: string
{
    // Administratorius per /admin (ir nepavykęs prisijungimas, kai dar nežinoma, kas jis).
    case Admin = 'admin';

    // Komanda serveryje (php artisan ...): administratoriaus id nėra.
    case Cli = 'cli';

    // Pati programa (WP-09).
    case System = 'system';
}
