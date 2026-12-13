<?php

namespace Tests\Integration;

use App\Media\MediaRegistry;
use App\Processing\GifStructure;
use App\Processing\RenderedImage;
use App\Processing\RenderedPreview;
use Jcupitt\Vips\Image;
use RuntimeException;
use Tests\Support\SyntheticImages;
use Tests\TestCase;

/**
 * MED3: GIF variantai iš tikro libvips.
 */
class GifRenderingTest extends TestCase
{
    public function test_the_view_of_an_animated_gif_moves_and_the_rest_are_still(): void
    {
        $rendered = $this->render(SyntheticImages::gif(480, 240, 3));

        $this->assertSame([480, 240], [$rendered->width, $rendered->height]);
        $this->assertSame('#dc1e1e', $rendered->avgColor);

        foreach (['thumb' => [400, 200, 1], 'view' => [480, 240, 3], 'web' => [480, 240, 1]] as $variant => [$width, $height, $frames]) {
            $image = $this->frames($rendered, $variant);
            $this->assertSame([$width, $height * $frames], [$image->width, $image->height], $variant);
        }

        $view = $this->preview($rendered, 'view');
        $this->assertSame(['webp', 'image/webp'], [$view->extension, $view->contentType]);
        $this->assertSame([100, 100, 100], $this->frames($rendered, 'view')->get('delay'));
    }

    public function test_a_single_frame_gif_has_an_ordinary_view(): void
    {
        $view = $this->preview($this->render(SyntheticImages::gif(64, 32, 1)), 'view');

        $this->assertSame('jpg', $view->extension);
    }

    public function test_an_animation_over_the_pixel_limit_stays_still(): void
    {
        config(['ftdsk.processing.max_animation_pixels' => 64 * 32 * 2]);

        $view = $this->preview($this->render(SyntheticImages::gif(64, 32, 3)), 'view');

        $this->assertSame('jpg', $view->extension);
    }

    public function test_an_animation_whose_result_is_too_heavy_stays_still(): void
    {
        config(['ftdsk.processing.max_animation_bytes' => 10]);

        $view = $this->preview($this->render(SyntheticImages::gif(64, 32, 3)), 'view');

        $this->assertSame('jpg', $view->extension);
    }

    public function test_a_canvas_over_the_limit_is_refused_before_any_pixel_is_decoded(): void
    {
        config(['ftdsk.processing.max_gif_canvas_pixels' => 64 * 32 - 1]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The GIF canvas is too large: 64x32.');

        $this->render(SyntheticImages::gif(64, 32, 1));
    }

    public function test_a_missing_still_variant_is_added_without_the_animation(): void
    {
        $rendered = $this->render(SyntheticImages::gif(64, 32, 3), ['web']);

        $this->assertSame(['web'], array_column($rendered->previews, 'variant'));
        $this->assertSame('jpg', $this->preview($rendered, 'web')->extension);
    }

    /**
     * libvips animacijos, nukirstos po pirmo kadro, klaida nelaiko – tik tyliai praranda kadrus.
     */
    public function test_a_truncated_animation_is_an_error_and_not_a_shorter_one(): void
    {
        $gif = SyntheticImages::gif(64, 32, 6);

        // Viduryje kadro, ties viduriu failo ir be paskutinių baitų.
        foreach ([intdiv(strlen($gif), 2), intdiv(strlen($gif) * 3, 4), strlen($gif) - 10] as $length) {
            try {
                $this->render(substr($gif, 0, $length));
                $this->fail("A GIF cut to $length bytes was rendered.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('truncated', $e->getMessage());
            }
        }
    }

    public function test_a_gif_without_the_closing_byte_is_whole(): void
    {
        $rendered = $this->render(substr(SyntheticImages::gif(64, 32, 3), 0, -1));

        $this->assertSame('webp', $this->preview($rendered, 'view')->extension);
    }

    public function test_a_gif_without_the_last_block_terminator_is_whole(): void
    {
        $gif = SyntheticImages::gif(64, 32, 3);

        $rendered = $this->render(substr($gif, 0, -2).';');

        $this->assertSame('webp', $this->preview($rendered, 'view')->extension);
    }

    public function test_a_gif_cut_after_a_frame_control_block_is_truncated(): void
    {
        $gif = SyntheticImages::gif(64, 32, 3);

        $this->assertTrue($this->isTruncated(substr($gif, 0, (int) strrpos($gif, "!\xF9") + 8)));
    }

    public function test_local_palettes_and_comments_are_walked_over(): void
    {
        // 1x1 GIF87a be bendros spalvų lentelės: komentaras ir kadras su sava keturių spalvų lentele.
        $gif = 'GIF87a'.pack('vv', 1, 1)."\x00\x00\x00"."!\xFE\x02ok\x00"
            .','.pack('vvvv', 0, 0, 1, 1)."\x81".str_repeat("\xFF", 12)."\x02\x02\x44\x01\x00;";

        $this->assertFalse($this->isTruncated($gif));
        $this->assertTrue($this->isTruncated(substr($gif, 0, -8)));
    }

    private function isTruncated(string $gif): bool
    {
        $path = tempnam(sys_get_temp_dir(), 'gif');
        file_put_contents($path, $gif);

        return GifStructure::isTruncated($path);
    }

    /**
     * @param  list<string>|null  $only
     */
    private function render(string $gif, ?array $only = null): RenderedImage
    {
        $path = tempnam(sys_get_temp_dir(), 'gif');
        file_put_contents($path, $gif);

        return MediaRegistry::current()->handlerFor('gif')->render($path, $only);
    }

    private function preview(RenderedImage $rendered, string $variant): RenderedPreview
    {
        return collect($rendered->previews)->firstOrFail(fn (RenderedPreview $preview) => $preview->variant === $variant);
    }

    /** Visi kadrai vienas po kitu. */
    private function frames(RenderedImage $rendered, string $variant): Image
    {
        $preview = $this->preview($rendered, $variant);

        return Image::newFromBuffer($preview->contents, $preview->extension === 'webp' ? 'n=-1' : '');
    }
}
