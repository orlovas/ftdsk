<?php

namespace App\Media;

use App\Processing\PreviewRenderer;
use App\Processing\RenderedImage;
use App\Processing\Signature;

/**
 * Nuotraukos (JPEG, HEIC, PNG, TIFF): parašas – Signature, variantai – PreviewRenderer (libvips).
 */
final class ImageHandler implements MediaHandler
{
    public function __construct(private readonly PreviewRenderer $renderer) {}

    /**
     * @return int<0, max>
     */
    public function headBytes(): int
    {
        return Signature::HEAD_BYTES;
    }

    public function recognises(string $head): bool
    {
        return Signature::detect($head) !== null;
    }

    public function render(string $path, ?array $only = null): RenderedImage
    {
        return $this->renderer->render($path, $only);
    }
}
