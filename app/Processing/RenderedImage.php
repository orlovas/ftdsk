<?php

namespace App\Processing;

/**
 * Vaizdo apdorojimo rezultatas: matmenys po pasukimo pagal EXIF, vidutinė spalva ir variantai.
 */
final readonly class RenderedImage
{
    /**
     * @param  list<RenderedPreview>  $previews
     * @param  string|null  $takenAt  EXIF fotografavimo laikas „2026-06-14 15:30:12“ fotoaparato laiku (be laiko juostos)
     */
    public function __construct(
        public int $width,
        public int $height,
        public string $avgColor,
        public array $previews,
        public ?string $takenAt = null,
    ) {}
}
