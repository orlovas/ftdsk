<?php

namespace App\Enums;

/**
 * Administratoriaus vaidmuo (D-201, D-204): owner gali visus veiksmus, support – skaityti ir išsiųsti prisijungimo nuorodą.
 * Teisės pagal vaidmenį – AdminAction::allows(), tikrina AuthorizeAdminAction.
 */
enum AdminRole: string
{
    case Owner = 'owner';
    case Support = 'support';
}
