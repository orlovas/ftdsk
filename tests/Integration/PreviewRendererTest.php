<?php

namespace Tests\Integration;

use App\Processing\PreviewRenderer;
use App\Processing\RenderedImage;
use App\Processing\RenderedPreview;
use Jcupitt\Vips\BandFormat;
use Jcupitt\Vips\Exception as VipsException;
use Jcupitt\Vips\Image;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SyntheticImages;
use Tests\TestCase;

/**
 * Variantų generavimas su tikru libvips (D-029): pasukimas, spalvos, metaduomenys, dydžiai.
 */
class PreviewRendererTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    /**
     * @return array<string, array{int}>
     */
    public static function orientations(): array
    {
        return ['normal' => [1], 'upside down' => [3], 'rotate 90 clockwise' => [6], 'rotate 90 counter-clockwise' => [8]];
    }

    #[DataProvider('orientations')]
    public function test_a_frame_rotated_by_exif_is_shown_upright(int $orientation): void
    {
        $rendered = $this->render(SyntheticImages::jpegWithOrientation(900, 600, $orientation));

        // Matmenys duomenų bazei – tokie, kokius mato žiūrovas, o ne kokie saugomi faile.
        $this->assertSame([900, 600], [$rendered->width, $rendered->height]);

        foreach ($rendered->previews as $preview) {
            $image = $this->decode($preview);

            $this->assertColour(SyntheticImages::RED, $image, 5, 5, "$orientation {$preview->variant} top-left");
            $this->assertColour(SyntheticImages::GREEN, $image, $image->width - 6, 5, "$orientation {$preview->variant} top-right");
            $this->assertColour(SyntheticImages::BLUE, $image, 5, $image->height - 6, "$orientation {$preview->variant} bottom-left");
            $this->assertColour(SyntheticImages::YELLOW, $image, $image->width - 6, $image->height - 6, "$orientation {$preview->variant} bottom-right");
        }
    }

    public function test_the_shot_time_is_read_from_exif_and_a_missing_or_unset_one_is_null(): void
    {
        $with = function (string $time): string {
            $image = SyntheticImages::upright(300, 200)->copy();
            $image->set('exif-ifd2-DateTimeOriginal', $time);

            return $image->jpegsave_buffer();
        };

        $this->assertSame('2026-06-14 15:30:12', $this->render($with('2026:06:14 15:30:12'))->takenAt);
        $this->assertNull($this->render($with('0000:00:00 00:00:00'))->takenAt);
        $this->assertNull($this->render(SyntheticImages::jpeg(SyntheticImages::upright(300, 200)))->takenAt);
    }

    public function test_previews_carry_no_metadata_while_the_original_has_gps(): void
    {
        $original = SyntheticImages::jpegWithOrientation(900, 600, 6, gps: true);

        // Sąlyga: originale GPS tikrai yra.
        $this->assertStringContainsString("Exif\0\0", $original);
        $this->assertContains('exif-ifd3-GPSLatitude', Image::newFromBuffer($original)->getFields());

        $rendered = $this->render($original);

        // D-283: trys variantai, ir „web“ – be metaduomenų.
        $this->assertCount(3, $rendered->previews);

        foreach ($rendered->previews as $preview) {
            // Baitų lygiu, nepriklausomai nuo libvips laukų: nei EXIF, nei GPS, nei XMP, nei ICC.
            foreach (['Exif', 'GPS', 'http://ns.adobe.com/xap', 'XMP ', 'EXIF', 'ICC_PROFILE', 'ICCP'] as $needle) {
                $this->assertStringNotContainsString($needle, $preview->contents, "{$preview->variant} contains $needle");
            }

            $fields = $this->decode($preview)->getFields();

            foreach (['exif-data', 'icc-profile-data', 'xmp-data', 'iptc-data', 'orientation'] as $field) {
                $this->assertNotContains($field, $fields, "{$preview->variant} has $field");
            }

            $this->assertSame([], array_values(array_filter($fields, fn (string $f): bool => str_starts_with($f, 'exif-'))));
        }
    }

    public function test_an_adobe_rgb_frame_keeps_its_colour_in_srgb(): void
    {
        $adobe = [200, 100, 100];
        $expected = SyntheticImages::adobeToSrgb($adobe);

        $rendered = $this->render(SyntheticImages::adobeRgbJpeg($adobe));

        // Sąlyga: be konvertavimo spalva būtų kita (reikšmė 200 sRGB erdvėje, o ne apie 227): tai ir yra „nublukimas“.
        $this->assertGreaterThan(20, $expected[0] - $adobe[0]);

        foreach ($rendered->previews as $preview) {
            $pixel = $this->decode($preview)->getpoint(50, 50);

            foreach ([0, 1, 2] as $band) {
                $this->assertEqualsWithDelta($expected[$band], $pixel[$band], 3, "{$preview->variant} band $band: expected ".implode(',', $expected).' got '.implode(',', $pixel));
            }
        }

        $actual = [hexdec(substr($rendered->avgColor, 1, 2)), hexdec(substr($rendered->avgColor, 3, 2)), hexdec(substr($rendered->avgColor, 5, 2))];

        foreach ([0, 1, 2] as $band) {
            $this->assertEqualsWithDelta($expected[$band], $actual[$band], 3, "average colour {$rendered->avgColor}");
        }
    }

    public function test_a_16_bit_tiff_keeps_its_colours(): void
    {
        $rendered = $this->render(SyntheticImages::tiff16(SyntheticImages::upright(800, 600)), 'tif');

        $this->assertSame([800, 600], [$rendered->width, $rendered->height]);
        $this->assertColour(SyntheticImages::RED, $this->decode($rendered->previews[1]), 5, 5, 'tiff top-left');
        $this->assertColour(SyntheticImages::YELLOW, $this->decode($rendered->previews[1]), 794, 594, 'tiff bottom-right');
    }

    public function test_a_transparent_png_is_flattened_onto_the_background(): void
    {
        // Pusiau permatomas raudonas: ant baltos turi gautis šviesiai raudona.
        $red = Image::black(400, 200, ['bands' => 3])->add([200, 0, 0])->bandjoin(128)->cast(BandFormat::UCHAR)->copy(['interpretation' => 'srgb']);

        $rendered = $this->render(SyntheticImages::png($red), 'png');

        foreach ($rendered->previews as $preview) {
            $pixel = $this->decode($preview)->getpoint(20, 20);

            $this->assertSame(3, $this->decode($preview)->bands);
            $this->assertEqualsWithDelta(227, $pixel[0], 3);
            $this->assertEqualsWithDelta(127, $pixel[1], 3);
        }
    }

    public function test_sizes_are_bound_by_the_longer_side_and_small_frames_are_not_enlarged(): void
    {
        $big = $this->render(SyntheticImages::jpeg(SyntheticImages::upright(3000, 2000)));
        $portrait = $this->render(SyntheticImages::jpeg(SyntheticImages::upright(2000, 3000)));
        $small = $this->render(SyntheticImages::jpeg(SyntheticImages::upright(300, 200)));

        // D-283: „web“ – 2048 px pagal ilgesnę kraštinę, mažesnis kadras nedidinamas.
        $this->assertSame(['thumb' => [400, 267], 'view' => [1600, 1067], 'web' => [2048, 1365]], $this->sizes($big));
        $this->assertSame(['thumb' => [267, 400], 'view' => [1067, 1600], 'web' => [1365, 2048]], $this->sizes($portrait));
        $this->assertSame(['thumb' => [300, 200], 'view' => [300, 200], 'web' => [300, 200]], $this->sizes($small));
    }

    public function test_thumb_is_webp_and_view_is_jpeg(): void
    {
        $rendered = $this->render(SyntheticImages::jpeg(SyntheticImages::upright(1200, 800)));

        [$thumb, $view] = $rendered->previews;

        $this->assertSame(['thumb', 'webp', 'image/webp'], [$thumb->variant, $thumb->extension, $thumb->contentType]);
        $this->assertSame('RIFF', substr($thumb->contents, 0, 4));
        $this->assertSame('WEBP', substr($thumb->contents, 8, 4));
        $this->assertSame(['view', 'jpg', 'image/jpeg'], [$view->variant, $view->extension, $view->contentType]);
        $this->assertSame("\xFF\xD8\xFF", substr($view->contents, 0, 3));
    }

    public function test_the_average_colour_is_that_of_the_frame(): void
    {
        $solid = Image::black(600, 400, ['bands' => 3])->add([100, 150, 200])->cast(BandFormat::UCHAR)->copy(['interpretation' => 'srgb']);

        $this->assertSame('#6496c8', $this->render(SyntheticImages::png($solid), 'png')->avgColor);
    }

    public function test_a_third_variant_is_one_line_of_configuration(): void
    {
        config(['ftdsk.processing.variants.zoom' => ['size' => 2400, 'format' => 'jpg', 'quality' => 85]]);

        $path = $this->file(SyntheticImages::jpeg(SyntheticImages::upright(3200, 2400)), 'jpg');
        $rendered = app(PreviewRenderer::class)->render($path);

        $this->assertSame(['thumb', 'view', 'web', 'zoom'], array_map(fn (RenderedPreview $p): string => $p->variant, $rendered->previews));
        $this->assertSame(['thumb' => [400, 300], 'view' => [1600, 1200], 'web' => [2048, 1536], 'zoom' => [2400, 1800]], $this->sizes($rendered));
    }

    public function test_a_truncated_file_is_an_error_and_not_a_half_grey_preview(): void
    {
        $this->expectException(VipsException::class);

        $this->render(SyntheticImages::truncated(SyntheticImages::jpeg(SyntheticImages::upright(1600, 1066))));
    }

    private function render(string $bytes, string $extension = 'jpg'): RenderedImage
    {
        return app(PreviewRenderer::class)->render($this->file($bytes, $extension));
    }

    private function file(string $bytes, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'render-');
        rename($path, $path.'.'.$extension);
        $path .= '.'.$extension;
        file_put_contents($path, $bytes);

        return $this->files[] = $path;
    }

    private function decode(RenderedPreview $preview): Image
    {
        return Image::newFromBuffer($preview->contents)->copyMemory();
    }

    /**
     * @return array<string, array{int, int}>
     */
    private function sizes(RenderedImage $rendered): array
    {
        $sizes = [];

        foreach ($rendered->previews as $preview) {
            $image = $this->decode($preview);
            $sizes[$preview->variant] = [$image->width, $image->height];
        }

        return $sizes;
    }

    /**
     * @param  list<int>  $rgb
     */
    private function assertColour(array $rgb, Image $image, int $x, int $y, string $message): void
    {
        $pixel = $image->getpoint($x, $y);

        foreach ([0, 1, 2] as $band) {
            $this->assertEqualsWithDelta($rgb[$band], $pixel[$band], 25, "$message: expected ".implode(',', $rgb).' got '.implode(',', $pixel));
        }
    }
}
