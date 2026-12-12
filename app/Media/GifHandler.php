<?php

namespace App\Media;

use App\Processing\AnimationRenderer;
use App\Processing\RenderedImage;
use App\Processing\RenderedPreview;

/**
 * GIF (MED3): parašas „GIF87a“/„GIF89a“, tinklelio ir „web size“ variantai – iš pirmo kadro, kaip nuotraukos, o peržiūra
 * („view“) – judantis WebP. Per didelė animacija (kadrų × pikselių arba rezultato baitų) lieka nejudanti, o per didelė
 * drobė – klaida: visi kadrai dekoduojami į atmintį.
 */
final class GifHandler implements MediaHandler
{
    private const HEADS = ['GIF87a', 'GIF89a'];

    public function __construct(
        private readonly ImageHandler $still,
        private readonly AnimationRenderer $animations,
    ) {}

    public function headBytes(): int
    {
        return 6;
    }

    public function recognises(string $head): bool
    {
        return in_array(substr($head, 0, 6), self::HEADS, true);
    }

    public function render(string $path, ?array $only = null): RenderedImage
    {
        $this->animations->assertDecodable($path);
        $still = $this->still->render($path, $only);
        $animation = $only === null || in_array('view', $only, true) ? $this->animations->render($path, 'view') : null;

        if ($animation === null) {
            return $still;
        }

        return new RenderedImage(
            $still->width,
            $still->height,
            $still->avgColor,
            array_map(fn (RenderedPreview $preview) => $preview->variant === 'view' ? $animation : $preview, $still->previews),
            $still->takenAt,
        );
    }
}
