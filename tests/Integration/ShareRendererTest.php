<?php

namespace Tests\Integration;

use App\Processing\ShareRenderer;
use Jcupitt\Vips\Image;
use Tests\Support\SyntheticImages;
use Tests\TestCase;

/**
 * Nuorodos paveikslas su tikru libvips: kadras, fonas, suliejimas ir užrašas.
 */
class ShareRendererTest extends TestCase
{
    private function render(string $view, ?string $label = null): Image
    {
        $jpeg = app(ShareRenderer::class)->render($view, $label);

        $this->assertLessThanOrEqual(config('ftdsk.share_image.max_bytes'), strlen($jpeg));
        $image = Image::newFromBuffer($jpeg);
        $this->assertSame([1200, 630, 3], [$image->width, $image->height, $image->bands]);
        $this->assertSame(0, $image->typeof('exif-data'));

        return $image;
    }

    private function quadrants(int $width, int $height): string
    {
        return SyntheticImages::jpegWithOrientation($width, $height, 1);
    }

    /**
     * @param  list<int|float>  $expected
     */
    private function assertColor(array $expected, Image $image, int $x, int $y, int $delta = 12): void
    {
        $actual = $image->getpoint($x, $y);

        foreach ($expected as $channel => $value) {
            $this->assertEqualsWithDelta($value, $actual[$channel], $delta, "taškas $x,$y");
        }
    }

    public function test_a_wide_photo_fills_the_frame_with_more_cut_from_the_bottom(): void
    {
        $image = $this->render($this->quadrants(900, 600));

        // 1200×800, viršuje nupjauta 56: ketvirčių riba iš 400 pakyla į 344.
        $this->assertColor(SyntheticImages::RED, $image, 10, 330);
        $this->assertColor(SyntheticImages::BLUE, $image, 10, 360);
        $this->assertColor(SyntheticImages::GREEN, $image, 1190, 10);
    }

    public function test_a_tall_photo_stands_whole_on_a_light_background(): void
    {
        $image = $this->render($this->quadrants(600, 900));

        $this->assertColor([243, 243, 243], $image, 200, 315, 3);
        $this->assertColor([243, 243, 243], $image, 1000, 315, 3);
        $this->assertColor(SyntheticImages::RED, $image, 400, 10);
        $this->assertColor(SyntheticImages::YELLOW, $image, 800, 620);
    }

    public function test_the_locked_image_is_blurred_darkened_and_labelled(): void
    {
        $view = $this->quadrants(900, 600);
        $image = $this->render($view, resource_path('share/locked-lt.png'));

        // Kampuose – tos pačios spalvos, patamsintos 55%.
        $this->assertColor(array_map(fn (int $value) => $value * 0.45, SyntheticImages::RED), $image, 10, 10);
        // Riba tarp ketvirčių nebe ryški: per 20 taškų pereina mažiau nei pusė spalvų skirtumo (99 → 13).
        $this->assertLessThan(43, abs($image->getpoint(590, 60)[0] - $image->getpoint(610, 60)[0]));
        // Užrašas baltas ir telpa į vidurinį kvadratą.
        $text = $image->extract_area(285, 0, 630, 630);
        $this->assertGreaterThan(240, $text->max());
        $this->assertLessThan(200, $image->extract_area(0, 0, 285, 630)->max());
    }

    public function test_a_heavy_image_is_written_at_a_lower_quality(): void
    {
        $view = SyntheticImages::photo(1600, 1067, 1)->writeToBuffer('.jpg', ['Q' => 90]);
        $first = strlen(app(ShareRenderer::class)->render($view, null));

        config(['ftdsk.share_image.max_bytes' => $first - 1]);

        $this->assertLessThan($first, strlen(app(ShareRenderer::class)->render($view, null)));
    }

    /** Smulkių detalių (čia – 8 taškų juodos ir baltos juostos) lieka tik keli atspalviai, o ne raštas. */
    public function test_fine_detail_does_not_survive_the_locked_image(): void
    {
        $stripes = str_repeat(str_repeat("\0", 8).str_repeat("\xff", 8), 56 * 600);
        $view = Image::newFromMemory($stripes, 896, 600, 1, 'uchar')->writeToBuffer('.jpg', ['Q' => 95]);

        $image = $this->render($view, resource_path('share/locked-lt.png'));
        $band = $image->extract_area(0, 0, 1200, 60)->extract_band(0);

        // Ryškiame paveiksle nuokrypis apie 127.
        $this->assertLessThan(10, $band->deviate());
    }
}
