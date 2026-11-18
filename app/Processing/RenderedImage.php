<?php

namespace App\Processing;

/**
 * Vaizdo apdorojimo rezultatas: matmenys po pasukimo pagal EXIF, vidutinė spalva ir variantai.
 */
final readonly class RenderedImage
{
    /**
     * @param  list<RenderedPreview>  $previews
     */
    public function __construct(
        public int $width,
        public int $height,
        public string $avgColor,
        public array $previews,
    ) {}
}
