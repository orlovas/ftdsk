<?php

namespace App\Enums;

/** Kada svečio klausiama el. pašto (albums.guest_email_ask, D-282). */
enum GuestEmailAsk: string
{
    // Atidarant galeriją.
    case Entry = 'entry';

    // Prie pirmos širdelės ar atsisiuntimo.
    case Action = 'action';

    // Prieš bet kokį atsisiuntimą (originalą, web dydį, ZIP, RAW); širdelėms adresas reikalingas ir taip.
    case Download = 'download';

    /**
     * Ką fotografas gali pasirinkti (ftdsk.favorites.download_ask_offered).
     *
     * @return list<self>
     */
    public static function offered(): array
    {
        return config('ftdsk.favorites.download_ask_offered') === true
            ? self::cases()
            : [self::Entry, self::Action];
    }
}
