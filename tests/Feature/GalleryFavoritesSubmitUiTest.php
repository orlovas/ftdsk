<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use App\Models\Photo;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * „Pasirinkite N“ sąsaja viešojoje galerijoje (docs/favorites.md): instrukcija, skaitiklis, „Pateikti“
 * ir patvirtinimo langas be inline scenarijų ir stilių.
 */
class GalleryFavoritesSubmitUiTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->ready('a.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_gallery_grid_renders_hidden_selection_panel_and_submit_dialog(): void
    {
        $response = $this->get($this->urlOf($this->album))->assertOk();
        $html = $response->getContent();

        $response->assertSee('id="favorites-list" hidden', false)
            ->assertSee('id="favorites-instruction" hidden', false)
            ->assertSee('id="favorites-counter"', false)
            ->assertSee('id="favorites-submitted" role="status" hidden', false)
            ->assertSee('id="favorites-submit" hidden', false)
            ->assertSee('id="favorites-submit-dialog"', false)
            ->assertSee('id="favorites-submit-form"', false)
            ->assertSee('id="favorites-submit-confirm"', false)
            ->assertSee(__('guests.gallery.submit'))
            ->assertSee(__('guests.gallery.submit_title'))
            ->assertSee(__('guests.gallery.submit_confirm'))
            ->assertSee(__('guests.gallery.submitted'));

        $this->assertSame(1, preg_match('/id="favorites-submit-form"[^>]*>.*?name="_token"/s', $html));
    }

    public function test_photo_page_renders_hidden_counter_and_submitted_status_without_submit_button(): void
    {
        $this->get($this->photoUrlOf($this->photo))->assertOk()
            ->assertSee('id="favorites-counter" hidden', false)
            ->assertSee('id="favorites-submitted" role="status" hidden', false)
            ->assertSee(__('guests.gallery.submitted_short'))
            ->assertDontSee('id="favorites-submit-dialog"', false)
            ->assertDontSee('id="favorites-list"', false)
            ->assertDontSee('id="favorites-submit"', false);
    }

    public function test_guest_locale_switches_submit_texts(): void
    {
        $otherLocale = Locales::other(Locales::default());
        $expected = __('guests.gallery', [], $otherLocale);

        $this->withCookie(GuestLocale::cookieName(), $otherLocale)
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee($expected['submit'])
            ->assertSee($expected['submit_title'])
            ->assertSee($expected['submit_confirm'])
            ->assertSee($expected['submitted']);
    }
}
