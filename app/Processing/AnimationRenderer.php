<?php

namespace App\Processing;

use Jcupitt\Vips\ForeignKeep;
use Jcupitt\Vips\Image;
use Jcupitt\Vips\Size;

/**
 * Judantis peržiūros variantas (animated WebP) iš daugiakadrio failo (MED3). Originalas tik skaitomas.
 * Dydis ir kokybė – to paties varianto iš config ftdsk.processing.variants.
 */
final class AnimationRenderer
{
    /**
     * @return RenderedPreview|null null – vienas kadras arba per didelė animacija
     */
    public function render(string $path, string $variant): ?RenderedPreview
    {
        $failOn = (string) config('ftdsk.processing.fail_on');
        $header = Image::newFromFile($path, ['fail_on' => $failOn]);
        $frames = $header->getType('n-pages') === 0 ? 1 : (int) $header->get('n-pages');

        if ($frames < 2 || $header->width * $header->height * $frames > (int) config('ftdsk.processing.max_animation_pixels')) {
            return null;
        }

        $size = (int) config("ftdsk.processing.variants.$variant.size");
        // „n=-1“ – visi kadrai; thumbnail mažina kiekvieną atskirai.
        $image = Image::thumbnail($path.'[n=-1]', $size, ['height' => $size, 'size' => Size::DOWN, 'fail_on' => $failOn]);

        // Permatomumas – ant tos pačios spalvos kaip nejudančių variantų.
        if ($image->hasAlpha()) {
            $image = $image->flatten(['background' => (array) config('ftdsk.processing.background')]);
        }

        return new RenderedPreview(
            $variant,
            $image->writeToBuffer('.webp', ['Q' => (int) config("ftdsk.processing.variants.$variant.quality"), 'keep' => ForeignKeep::NONE]),
            'webp',
            'image/webp',
        );
    }
}
