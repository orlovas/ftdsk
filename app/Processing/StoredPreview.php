<?php

namespace App\Processing;

/**
 * Jau įrašytas varianto objektas: ką reikia užfiksuoti lentelėje previews.
 */
final readonly class StoredPreview
{
    public function __construct(
        public string $variant,
        public string $key,
        public int $bytes,
    ) {}
}
