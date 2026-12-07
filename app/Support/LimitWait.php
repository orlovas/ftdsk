<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Kiek minučių liko iki ribos pabaigos – žinutei „pabandykite po N min.“. Vienintelė vieta (8 taisyklė): prisijungimo
 * forma, galerijos slaptažodis ir administravimo prisijungimo nuorodos. Mažiausiai 1, kad nebūtų „po 0 min.“.
 */
final class LimitWait
{
    public static function minutes(string $key): int
    {
        return max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
    }
}
