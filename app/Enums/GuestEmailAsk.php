<?php

namespace App\Enums;

/** Kada svečio klausiama el. pašto (albums.guest_email_ask, D-282). */
enum GuestEmailAsk: string
{
    // Atidarant galeriją.
    case Entry = 'entry';

    // Prie pirmos širdelės ar atsisiuntimo.
    case Action = 'action';
}
