<?php

namespace Tests\Feature;

use App\Processing\ShareFrame;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShareFrameTest extends TestCase
{
    /**
     * @return array<string, array{int, int, list<int>}> plotis, aukštis, [width, height, cropLeft, cropTop, padLeft]
     */
    public static function frames(): array
    {
        return [
            // 1200×800: iš 170 perteklinių taškų trečdalis nupjaunamas viršuje.
            'landscape 3:2' => [6000, 4000, [1200, 800, 0, 56, 0]],
            // Platesnė už kadrą: perteklinis plotis – po lygiai.
            'panorama' => [3000, 1000, [1890, 630, 345, 0, 0]],
            'exactly the frame' => [1200, 630, [1200, 630, 0, 0, 0]],
            'portrait' => [4000, 6000, [420, 630, 0, 0, 390]],
            'square is not wider than tall' => [1000, 1000, [630, 630, 0, 0, 285]],
            'a very thin strip' => [2, 9000, [1, 630, 0, 0, 599]],
        ];
    }

    /**
     * @param  list<int>  $expected
     */
    #[DataProvider('frames')]
    public function test_the_photo_fills_a_wide_frame_or_is_shown_whole(int $width, int $height, array $expected): void
    {
        $frame = ShareFrame::of($width, $height, 1200, 630);

        $this->assertSame($expected, [$frame->width, $frame->height, $frame->cropLeft, $frame->cropTop, $frame->padLeft]);
    }
}
