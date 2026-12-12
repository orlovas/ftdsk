<?php

namespace App\Processing;

use App\Support\StreamPath;
use Jcupitt\Vips\ForeignKeep;
use Jcupitt\Vips\Image;
use Jcupitt\Vips\Size;
use RuntimeException;

/**
 * Judantis peržiūros variantas (animated WebP) iš daugiakadrio failo (MED3). Originalas tik skaitomas.
 * Dydis ir kokybė – to paties varianto iš config ftdsk.processing.variants.
 */
final class AnimationRenderer
{
    /**
     * Nukirstą failą libvips gali priimti su mažiau kadrų (GifStructure).
     * GIF drobė dekoduojama į atmintį visa, todėl kelių baitų failas su milžiniška drobe užmuštų darbuotoją.
     * Matmenys skaitomi iš antraštės, pikseliai dar nedekoduojami. Kviečiama prieš bet kurį variantą.
     *
     * @throws RuntimeException nuotrauka tampa „failed“
     */
    public function assertDecodable(string $path): void
    {
        if (GifStructure::isTruncated($path)) {
            throw new RuntimeException('The GIF file is truncated.');
        }

        $header = Image::newFromFile($path, ['fail_on' => (string) config('ftdsk.processing.fail_on')]);

        if ($header->width * $header->height > (int) config('ftdsk.processing.max_gif_canvas_pixels')) {
            throw new RuntimeException("The GIF canvas is too large: {$header->width}x{$header->height}.");
        }
    }

    /**
     * @return RenderedPreview|null null – vienas kadras, per daug pikselių arba per sunkus rezultatas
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

        $contents = $this->encode($image, (int) config("ftdsk.processing.variants.$variant.quality"));

        return $contents === null ? null : new RenderedPreview($variant, $contents, 'webp', 'image/webp');
    }

    /**
     * Koduojama į laikiną failą (jį pašalina pats PHP): į atmintį skaitoma tik tai, kas telpa į ribą.
     */
    private function encode(Image $image, int $quality): ?string
    {
        $temporary = tmpfile() ?: throw new RuntimeException('Cannot create a temporary file.');

        try {
            $path = StreamPath::of($temporary);
            $image->webpsave($path, ['Q' => $quality, 'keep' => ForeignKeep::NONE]);
            clearstatcache(true, $path);

            return filesize($path) > (int) config('ftdsk.processing.max_animation_bytes') ? null : (string) file_get_contents($path);
        } finally {
            fclose($temporary);
        }
    }
}
