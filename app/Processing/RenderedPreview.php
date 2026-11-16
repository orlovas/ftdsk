<?php

namespace App\Processing;

/**
 * Vienas sugeneruotas varianto failas, dar neįrašytas į saugyklą.
 */
final readonly class RenderedPreview
{
    public function __construct(
        public string $variant,
        public string $contents,
        public string $extension,
        public string $contentType,
    ) {}
}
