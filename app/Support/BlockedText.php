<?php

namespace App\Support;

use App\Models\Album;

/** Operatoriaus blokavimas fotografo ekranuose (D-272): data ir priežastis, kaip laiške fotografui. */
final class BlockedText
{
    public static function owner(?Album $album): ?string
    {
        return $album?->blocked_at === null ? null : (string) __('ftdsk.blocked.owner', [
            'date' => DisplayTime::format($album->blocked_at),
            'reason' => (string) $album->blocked_reason,
            'email' => (string) config('ftdsk.landing.contact_email'),
        ]);
    }
}
