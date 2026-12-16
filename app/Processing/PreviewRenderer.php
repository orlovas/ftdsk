<?php

namespace App\Processing;

use InvalidArgumentException;
use Jcupitt\Vips\BandFormat;
use Jcupitt\Vips\ForeignKeep;
use Jcupitt\Vips\Image;
use Jcupitt\Vips\Size;
use RuntimeException;

/**
 * Originalo failas → variantai (D-029, 3 žingsnis): pasukimas pagal EXIF, sRGB, visi metaduomenys išmesti.
 * Variantų sąrašas ateina iš config/ftdsk.php, todėl trečias sluoksnis (Q-051, Q-058) – viena eilutė ten.
 * Originalas čia tik skaitomas; niekas jo nerašo.
 */
final class PreviewRenderer
{
    /**
     * @param  array<string, array{size: int, format: string, quality: int}>  $variants
     * @param  list<int>  $background  spalva, ant kurios paliekamas permatomumas (R, G, B)
     * @param  string  $failOn  „warning“: dekoderio įspėjimas jau klaida, nes nukirstas failas neturi tapti pusiau pilku vaizdu
     */
    public function __construct(
        private readonly array $variants,
        private readonly string $failOn,
        private readonly array $background,
        private readonly int $maxPixels = 0,
    ) {}

    /**
     * @param  list<string>|null  $only  tik šie variantai (trūkstamo varianto papildymas, PreviewBackfill); null – visi
     */
    public function render(string $path, ?array $only = null): RenderedImage
    {
        // Matmenys po pasukimo: autorot tik apverčia ašis, pikselių dar nedekoduoja.
        $upright = Image::newFromFile($path, ['fail_on' => $this->failOn])->autorot();
        $width = $upright->width;
        $height = $upright->height;

        if ($this->maxPixels > 0 && $width * $height > $this->maxPixels) {
            throw new RuntimeException("The image is too large: {$width}x{$height}.");
        }

        $previews = [];
        $smallest = null;
        $smallestSize = PHP_INT_MAX;

        $variants = $only === null ? $this->variants : array_intersect_key($this->variants, array_flip($only));

        foreach ($variants as $name => $variant) {
            // Vienodas dydis abiem kraštinėms: ilgesnė kraštinė lygi „size“, nedidinama (Size::DOWN).
            $image = Image::thumbnail($path, $variant['size'], [
                'height' => $variant['size'],
                'size' => Size::DOWN,
                'export_profile' => 'srgb',
                'fail_on' => $this->failOn,
            ]);

            // Į atmintį vieną kartą: kitaip vidutinei spalvai ir kodavimui dekoduotų du kartus.
            $image = $this->toSrgb8($image)->copyMemory();

            [$extension, $contentType] = $this->formatOf($variant['format']);

            $previews[] = new RenderedPreview(
                $name,
                $image->writeToBuffer($extension, ['Q' => $variant['quality'], 'keep' => ForeignKeep::NONE]),
                ltrim($extension, '.'),
                $contentType,
            );

            if ($variant['size'] < $smallestSize) {
                $smallest = $image;
                $smallestSize = $variant['size'];
            }
        }

        if ($smallest === null) {
            throw new InvalidArgumentException('No preview variants are configured.');
        }

        return new RenderedImage($width, $height, $this->averageColor($smallest), $previews, $this->takenAt($upright));
    }

    /**
     * Fotografavimo laikas iš EXIF (D-367). Peržiūrose metaduomenų nėra, todėl jis imamas iš originalo.
     * Reikšmė libvips'e – „2026:06:14 15:30:12 (…, ASCII, 20 components, 20 bytes)“. Neįrašytas laikrodis
     * („0000:00:00 …“) ar neįmanoma data – kaip be laiko.
     */
    private function takenAt(Image $image): ?string
    {
        $field = 'exif-ifd2-DateTimeOriginal';

        if ($image->getType($field) === 0
            || preg_match('/^(\d{4}):(\d{2}):(\d{2}) ([01]\d|2[0-3]):([0-5]\d):([0-5]\d)/', (string) $image->get($field), $m) !== 1
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return "$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]";
    }

    /**
     * 8 bitų sRGB be permatomumo: JPEG neturi alfa kanalo, o 16 bitų TIFF ir pilki vaizdai kodavimui reikalauja tvarkos.
     */
    private function toSrgb8(Image $image): Image
    {
        if ($image->hasAlpha()) {
            $image = $image->flatten(['background' => $this->background]);
        }

        if ($image->bands < 3) {
            $image = $image->colourspace('srgb');
        }

        if ($image->format !== BandFormat::UCHAR) {
            $image = $image->cast(BandFormat::UCHAR);
        }

        return $image;
    }

    private function averageColor(Image $image): string
    {
        return sprintf(
            '#%02x%02x%02x',
            (int) round($image->extract_band(0)->avg()),
            (int) round($image->extract_band(1)->avg()),
            (int) round($image->extract_band(2)->avg()),
        );
    }

    /**
     * @return array{string, string} [vips priedėlis, Content-Type]
     */
    private function formatOf(string $format): array
    {
        return match ($format) {
            'jpg' => ['.jpg', 'image/jpeg'],
            'webp' => ['.webp', 'image/webp'],
            default => throw new InvalidArgumentException('Unsupported preview format: '.$format),
        };
    }
}
