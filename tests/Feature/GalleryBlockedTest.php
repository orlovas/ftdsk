<?php

namespace Tests\Feature;

use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * D-272: užblokuotą galeriją svečias mato kaip „neprieinama“ visais adresais; pavadinimo ir peržiūrų nėra, niekas netrinama.
 * Fotografas kabinete mato blokavimą ir priežastį.
 */
class GalleryBlockedTest extends TestCase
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

    public function test_every_gallery_address_answers_unavailable_without_title_or_previews(): void
    {
        $photo = $this->ready('a.jpg');
        $this->album->forceFill(['access_mode' => 'open', 'blocked_at' => now(), 'blocked_reason' => 'Priežastis.'])->save();

                $responses = [
            $this->asNewBrowser()->get($this->urlOf($this->album)),
            $this->asNewBrowser()->get($this->photoUrlOf($photo)),
            $this->asNewBrowser()->get($this->downloadUrlOf($photo)),
            $this->asNewBrowser()->get($this->urlOf($this->album).'/zip'),
            $this->asNewBrowser()->get($this->urlOf($this->album).'/zip/'.strtolower((string) Str::ulid())),
            $this->asNewBrowser()->post($this->urlOf($this->album), ['password' => 'x']),
        ];

        foreach ($responses as $response) {
            $response->assertStatus(451)
                ->assertSee('Galerija neprieinama')
                ->assertDontSee('Vestuvės')
                ->assertDontSee('Priežastis.')
                ->assertDontSee($this->keyOf($photo, 'thumb'), false)
                ->assertHeader('X-Robots-Tag', 'noindex');
        }

        $this->assertSame(1, Photo::query()->whereKey($photo->id)->whereNull('deleted_at')->count());
    }

    public function test_the_photographer_sees_the_block_and_its_reason(): void
    {
        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Svetimos nuotraukos.'])->save();

        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertOk()->assertSee('Užblokuota');
        $this->asDevice($this->ownerDevice)->get(route('app.albums.show', ['album' => $this->album->id]))->assertOk()->assertSee('Priežastis: Svetimos nuotraukos.');
    }
}
