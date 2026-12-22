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

    /** Tikslus laikas su laiko juosta, kai svarbi sekundė: „2026-12-22 09:41:07 (Europe/Vilnius, UTC+02:00)“. */
    public static function exact(CarbonInterface $time): string
    {
        return $time->copy()->setTimezone((string) config('ftdsk.display_timezone'))->format('Y-m-d H:i:s (e, \U\T\CP)');
    }

    /** Iki kada galima atkurti tai, kas ištrinta $deletedAt, fotografo laiku. */
    public static function trashUntil(?CarbonInterface $deletedAt): ?string
    {
        return self::format($deletedAt?->copy()->addDays((int) config('ftdsk.trash.days')));
    }
}
