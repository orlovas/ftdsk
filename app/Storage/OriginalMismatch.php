<?php

namespace App\Storage;

use RuntimeException;

/**
 * Tai, kas dabar guli originalų saugykloje, nesutampa su tuo, ką apie nuotrauką žino duomenų bazė (dydis ar SHA-256).
 * Kopijuoti tokio objekto negalima: antra „kopija“ įtvirtintų sugadintą originalą. Pakartojimas nepadės.
 */
final class OriginalMismatch extends RuntimeException
{
    public static function of(string $key, int $expectedBytes, string $expectedSha256, int $actualBytes, string $actualSha256): self
    {
        return new self(sprintf(
            'Original %s differs from the database: expected %d bytes / %s, got %d bytes / %s.',
            $key,
            $expectedBytes,
            $expectedSha256,
            $actualBytes,
            $actualSha256,
        ));
    }
}
