<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Vienos nuotraukos peržiūros žymėjimas, kuriuo remiasi ftdsk.css išdėstymas. Pačius išdėstymus naršyklėje
 * tikrina tests/browser/photo.mjs.
 */
class GalleryPhotoViewerTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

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

    public function test_the_controls_lie_over_the_frame_and_the_page_reaches_the_screen_edges(): void
    {
        $photo = $this->ready('a.jpg');

        $this->get($this->photoUrlOf($photo))
            ->assertOk()
            ->assertSee('content="width=device-width, initial-scale=1, viewport-fit=cover"', false)
            ->assertSeeInOrder(['class="viewer__frame"', 'class="viewer__chrome"', 'class="link viewer__back"', 'class="viewer__report"', 'data-heart=', 'id="photo-save"'], false);
    }

    public function test_the_page_loads_the_scripts_that_turn_photos_without_a_reload(): void
    {
        $photo = $this->ready('a.jpg');

        $this->get($this->photoUrlOf($photo))
            ->assertSeeInOrder(['js/favorites.js', 'id="viewer-config"', 'js/photo.js', 'js/download-sheet.js', 'js/viewer.js', 'js/gestures.js'], false);
    }

    public function test_without_downloads_the_controls_are_marked_so_the_heart_can_be_centred(): void
    {
        $photo = $this->ready('a.jpg');
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas'])->assertRedirect();

        $this->get($this->photoUrlOf($photo))
            ->assertOk()
            ->assertSee('class="viewer__chrome viewer__chrome--no-download"', false)
            ->assertDontSee('viewer__downloads', false);
    }

    public function test_a_photo_without_the_web_size_offers_only_the_original(): void
    {
        $photo = $this->ready('a.jpg');

        $this->get($this->photoUrlOf($photo))
            ->assertSee('id="photo-save"', false)
            ->assertDontSee('viewer__web', false);
    }

    public function test_without_hearts_the_controls_are_marked_so_the_downloads_can_be_centred(): void
    {
        $photo = $this->ready('a.jpg');

        $html = view('gallery.photo', [
            'album' => $this->album,
            'tile' => [
                'id' => $photo->id, 'url' => '/p', 'thumb' => '/t.jpg', 'view' => '/v.jpg', 'web' => false,
                'width' => 600, 'height' => 400, 'style' => '--ratio: 1.5', 'section' => '', 'seq' => 1, 'color' => null,
            ],
            'number' => 1, 'count' => 1, 'previous' => null, 'next' => null, 'back' => '/g',
            'download' => '/d', 'webSize' => null, 'favorites' => null, 'script' => [],
        ])->render();

        $this->assertStringContainsString('class="viewer__chrome viewer__chrome--no-marks"', $html);
        $this->assertStringNotContainsString('viewer__mark', $html);
    }
}
