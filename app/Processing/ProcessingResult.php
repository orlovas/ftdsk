<?php

namespace App\Processing;

/**
 * Viskas, ką apdorojimas įrašo nuotraukai pereinant į „ready“ (D-029, D-043).
 */
final readonly class ProcessingResult
{
    /**
     * @param  list<StoredPreview>  $previews
     */
    public function __construct(
        public string $crc32,
        public string $sha256,
        public int $width,
        public int $height,
        public string $avgColor,
        public array $previews,
        public ?string $takenAt = null,
    ) {}
}
