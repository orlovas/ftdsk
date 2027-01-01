<?php

namespace Tests\Feature;

use App\Models\Preview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Q-067: pasirašytas peržiūros adresas nepakitęs pasiekia galerijos puslapį ir web dydžio nukreipimą.
 */
class SignedPreviewAddressTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const SIGNED = '\?token=HS256-[A-Za-z0-9_-]{43}&expires=\d{10}';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_the_gallery_and_the_web_size_redirect_give_signed_addresses(): void
    {
        $photo = $this->ready('a.jpg');
        $web = new Preview;
        $web->forceFill(['photo_id' => $photo->id, 'variant' => 'web', 'key' => 'p/a/b/web-0123456789abcdef.jpg', 'bytes' => 12])->save();
        config(['ftdsk.previews.driver' => 'bunny', 'ftdsk.previews.bunny.zone' => 'zone', 'ftdsk.previews.bunny.access_key' => 'key',
            'ftdsk.previews.bunny.public_url' => 'https://ftdsk.b-cdn.net', 'ftdsk.previews.bunny.token_key' => 'bunny-token-key']);

        $page = html_entity_decode((string) $this->get($this->urlOf($this->album))->assertOk()->getContent());
        $this->assertMatchesRegularExpression('#src="https://ftdsk\.b-cdn\.net/'.preg_quote($this->keyOf($photo, 'thumb'), '#').self::SIGNED.'"#', $page);

        $location = (string) $this->get($this->photoUrlOf($photo).'/web')->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('#^https://ftdsk\.b-cdn\.net/p/a/b/web-0123456789abcdef\.jpg'.self::SIGNED.'$#', $location);
    }
}
