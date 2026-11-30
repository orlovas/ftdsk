<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Laikas fotografui: programa ir duomenų bazė dirba UTC, rodoma ftdsk.display_timezone.
 */
final class DisplayTime
{
    public static function format(?CarbonInterface $time): ?string
    {
        return $time?->copy()->setTimezone((string) config('ftdsk.display_timezone'))->format('Y-m-d H:i');
    }
}
