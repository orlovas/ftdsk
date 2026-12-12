<?php

namespace Tests\Integration;

use App\Media\MediaRegistry;
use App\Processing\RenderedImage;
use App\Processing\RenderedPreview;
use Jcupitt\Vips\Image;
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

    private function render(string $gif): RenderedImage
    {
        $path = tempnam(sys_get_temp_dir(), 'gif');
        file_put_contents($path, $gif);

        return MediaRegistry::current()->handlerFor('gif')->render($path);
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
