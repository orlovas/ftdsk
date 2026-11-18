<?php

namespace Tests\Integration;

use App\Processing\Signature;
use Jcupitt\Vips\Config;
use Jcupitt\Vips\Image;
use Tests\Support\SyntheticImages;
use Tests\TestCase;

/**
 * Ar atvaizdas (Dockerfile) skaito visus leidžiamus tipus, įskaitant HEIC ir TIFF (B-02, PR 3).
 * Failai sugeneruojami čia pat; testas paleidžiamas ten, kur yra libvips: „make test“ ir CI darbe „stack“.
 */
class ImageSupportTest extends TestCase
{
    public function test_libvips_is_new_enough_for_the_options_the_renderer_uses(): void
    {
        // php-vips įkelia libvips tik pirmą kartą panaudojus; be to versijos tikrinimas meta klaidą.
        Image::black(1, 1);

        $this->assertTrue(Config::atLeast(8, 15), 'libvips '.Config::version().' is older than 8.15 (the "keep" save option).');
    }

    public function test_every_allowed_type_is_written_recognised_and_read_back(): void
    {
        $image = SyntheticImages::upright(640, 480);

        $files = [
            'jpeg' => SyntheticImages::jpeg($image),
            'png' => SyntheticImages::png($image),
            'tiff' => SyntheticImages::tiff16($image),
            'heic' => SyntheticImages::heic($image),
        ];

        foreach ($files as $type => $bytes) {
            $this->assertSame($type, Signature::detect(substr($bytes, 0, Signature::HEAD_BYTES)), "$type signature");

            $path = tempnam(sys_get_temp_dir(), 'support-');
            file_put_contents($path, $bytes);

            try {
                $read = Image::newFromFile($path);

                $this->assertSame([640, 480], [$read->width, $read->height], "$type size");

                // HEIC ir JPEG koduojami su nuostoliais, todėl spalva lyginama su paklaida.
                $pixel = $this->pixel($read->copyMemory(), 10, 10);

                foreach ([0, 1, 2] as $band) {
                    $this->assertEqualsWithDelta(SyntheticImages::RED[$band], $pixel[$band], 25, "$type top-left pixel: ".implode(',', $pixel));
                }
            } finally {
                unlink($path);
            }
        }
    }

    /**
     * @return list<float>
     */
    private function pixel(Image $image, int $x, int $y): array
    {
        $pixel = $image->getpoint($x, $y);

        // 16 bitų TIFF grąžina reikšmes iki 65535: lyginama 8 bitų skalėje.
        return $image->format === 'ushort' ? array_map(fn (float $v): float => round($v / 257), $pixel) : array_map(fn (float $v): float => round($v), $pixel);
    }
}
