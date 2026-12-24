<?php

namespace App\Processing;

use Jcupitt\Vips\BandFormat;
use Jcupitt\Vips\BlendMode;
use Jcupitt\Vips\ForeignKeep;
use Jcupitt\Vips\Image;
use Jcupitt\Vips\Size;

/**
 * Nuorodos paveikslas su libvips. „view“ variantas jau pasuktas, sRGB ir be metaduomenų (PreviewRenderer), todėl
 * originalas neimamas. Sulietas paveikslas pirma sumažinamas iki keliasdešimties taškų: iš jo nuotraukos atkurti
 * negalima, kad ir kaip būtų ryškinama.
 */
final class VipsShareRenderer implements ShareRenderer
{
    /**
     * @param  array{width: int, height: int, background: list<int>, quality: int, quality_step: int, max_bytes: int,
     *     locked: array{shrink_width: int, blur: float, darken: float}}  $config  ftdsk.share_image
     */
    public function __construct(private readonly array $config) {}

    public function render(string $view, ?string $label): string
    {
        $image = $this->framed($view);

        if ($label !== null) {
            $image = $this->locked($image, $label);
        }

        $quality = $this->config['quality'];

        do {
            $jpeg = $image->writeToBuffer('.jpg', ['Q' => $quality, 'keep' => ForeignKeep::NONE]);
            $quality -= $this->config['quality_step'];
        } while (strlen($jpeg) > $this->config['max_bytes'] && $quality > 0);

        return $jpeg;
    }

    private function framed(string $view): Image
    {
        ['width' => $width, 'height' => $height] = $this->config;
        $source = Image::newFromBuffer($view);
        $frame = ShareFrame::of($source->width, $source->height, $width, $height);

        return Image::thumbnail_buffer($view, $frame->width, ['height' => $frame->height, 'size' => Size::FORCE])
            ->extract_area($frame->cropLeft, $frame->cropTop, min($frame->width, $width), $height)
            ->embed($frame->padLeft, 0, $width, $height, ['extend' => 'background', 'background' => $this->config['background']])
            ->copyMemory();
    }

    private function locked(Image $image, string $label): Image
    {
        ['shrink_width' => $small, 'blur' => $blur, 'darken' => $darken] = $this->config['locked'];
        $shrunk = $image->resize($small / $image->width)->copyMemory();

        return $shrunk
            ->resize($image->width / $shrunk->width, ['vscale' => $image->height / $shrunk->height, 'kernel' => 'cubic'])
            ->gaussblur($blur)
            ->linear(1 - $darken, 0)
            ->cast(BandFormat::UCHAR)
            ->composite2(Image::newFromFile($label), BlendMode::OVER)
            ->flatten()
            ->cast(BandFormat::UCHAR);
    }
}
