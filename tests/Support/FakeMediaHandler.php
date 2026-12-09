<?php

namespace Tests\Support;

use App\Media\MediaHandler;
use App\Processing\RenderedImage;
use App\Processing\RenderedPreview;

/**
 * Išgalvotas medijos tipas „fake“ (plėtinys .xyz, turinys prasideda „FAKE“): įrodo, kad naują tipą galima pridėti
 * vien config įrašu ir klase (MED1). Produkcijoje jo nėra.
 */
final class FakeMediaHandler implements MediaHandler
{
    public function headBytes(): int
    {
        return 4;
    }

    public function recognises(string $head): bool
    {
        return $head === 'FAKE';
    }

    public function render(string $path, ?array $only = null): RenderedImage
    {
        return new RenderedImage(1920, 1080, '#336699', [
            new RenderedPreview('thumb', 'thumb-bytes', 'webp', 'image/webp'),
            new RenderedPreview('view', 'view-bytes', 'jpg', 'image/jpeg'),
        ]);
    }
}
