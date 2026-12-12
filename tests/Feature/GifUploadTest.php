<?php

namespace Tests\Feature;

use App\Media\GifHandler;
use App\Media\MediaRegistry;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\SyntheticImages;
use Tests\TestCase;

/**
 * MED3: GIF – atskiras medijos tipas.
 */
class GifUploadTest extends TestCase
{
    public function test_gif_is_its_own_media_type_with_the_account_file_limit(): void
    {
        $type = MediaRegistry::current()->forExtension('GIF');

        $this->assertSame('gif', $type?->kind);
        $this->assertSame('image/gif', MediaRegistry::current()->contentType('gif'));
        // D-348: savos ribos nėra, todėl galioja paskyros.
        $this->assertSame(1234, $type->fileLimit(1234));
    }

    #[TestWith(['GIF87a', true])]
    #[TestWith(['GIF89a', true])]
    #[TestWith(['GIF90a', false])]
    #[TestWith(["\x89PNG\r\n", false])]
    public function test_the_content_is_recognised_by_its_first_bytes(string $head, bool $expected): void
    {
        $handler = app(GifHandler::class);

        $this->assertSame($expected, $handler->recognises($head));
        $this->assertSame(6, $handler->headBytes());
    }

    public function test_the_synthetic_gif_is_a_gif(): void
    {
        $this->assertSame([8, 4], array_slice((array) getimagesizefromstring(SyntheticImages::gif(8, 4, 2)), 0, 2));
    }
}
