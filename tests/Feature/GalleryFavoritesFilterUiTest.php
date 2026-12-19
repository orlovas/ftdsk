<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use App\Models\Photo;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Viešosios galerijos filtras „tik pažymėtos“ (docs/favorites.md): mygtukas ir tuščia būsena tinklelyje,
 * nerodoma vienos nuotraukos puslapyje.
 */
class GalleryFavoritesFilterUiTest extends TestCase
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

    public function test_gallery_grid_renders_hidden_filter_controls_with_accessible_status(): void
    {
        $this->get($this->urlOf($this->album))->assertOk()
            ->assertSee('id="favorites-filter" aria-pressed="false" hidden', false)
            ->assertSee('id="favorites-filter-empty" hidden', false)
            ->assertSee('id="favorites-filter-reset"', false)
            ->assertSee('role="status">'.__('guests.gallery.filter_empty'), false)
            ->assertSee(__('guests.gallery.filter_show_all'));
    }

    public function test_photo_page_does_not_render_filter_controls(): void
    {
        $this->get($this->photoUrlOf($this->photo))->assertOk()
            ->assertDontSee('id="favorites-filter"', false)
            ->assertDontSee('id="favorites-filter-empty"', false);
    }

    public function test_guest_locale_switches_filter_texts(): void
    {
        $otherLocale = Locales::other(Locales::default());
        $expected = __('guests.gallery', [], $otherLocale);

        $this->withCookie(GuestLocale::cookieName(), $otherLocale)
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee($expected['filter_empty'])
            ->assertSee($expected['filter_show_all']);
    }
}
