<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Http\GuestLocale;
use App\Storage\PreviewStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * D-078: skaidrių peržiūra svečio galerijoje (mygtukai, perdanga, intervalai, skyriai, prieiga ir kalbos).
 */
class GallerySlideshowTest extends TestCase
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

    public function test_open_gallery_renders_slideshow_controls_without_leaking_other_view_urls(): void
    {
        $first = $this->ready('a.jpg');
        $second = $this->ready('b.jpg');
        $store = app(PreviewStore::class);

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('data-cover-id="'.$first->id.'"', false)
            ->assertSee('data-slideshow-open hidden', false)
            ->assertSee('id="slideshow" role="dialog" aria-modal="true" tabindex="-1"', false)
            // Pauzės būseną pasako tekstas, todėl aria-pressed čia nėra.
            ->assertSee('id="slideshow-toggle">'.__('ftdsk.gallery.slideshow.pause').'</button>', false)
            ->assertSee('data-slideshow-interval="5" aria-pressed="true"', false)
            ->assertSee('data-slideshow-interval="8" aria-pressed="false"', false)
            ->assertSee('data-slideshow-interval="10" aria-pressed="false"', false)
            ->assertSee('id="slideshow-config"', false)
            ->assertSee('js/slideshow.js', false)
            ->assertDontSee('id="slideshow-scope"', false)
            ->assertDontSee($store->url($this->keyOf($second, 'view')), false);
    }

    public function test_empty_gallery_renders_no_slideshow_markup_or_script(): void
    {
        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertDontSee('id="slideshow"', false)
            ->assertDontSee('data-slideshow-open', false)
            ->assertDontSee('js/slideshow.js', false);
    }

    public function test_sectioned_gallery_adds_section_triggers_and_scope_toggle(): void
    {
        $this->ready('a.jpg');
        $this->ready('Ceremonija/b.jpg');
        $this->ready('Vakaras/c.jpg');

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('data-slideshow-section="Ceremonija"', false)
            ->assertSee('data-slideshow-section="Vakaras"', false)
            ->assertSee('data-section=""', false)
            ->assertSee('data-section="Ceremonija"', false)
            ->assertSee('id="slideshow-scope"', false)
            ->assertSee('data-slideshow-scope="all" aria-pressed="true"', false)
            ->assertSee('data-slideshow-scope="section" aria-pressed="false"', false);
    }

    public function test_locked_closed_and_blocked_galleries_omit_slideshow_while_unlocked_modes_include_it(): void
    {
        $this->ready('a.jpg');

        $this->album->forceFill([
            'access_mode' => AccessMode::Password,
            'password_hash' => Hash::make('slaptas'),
        ])->save();

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertDontSee('id="slideshow"', false)
            ->assertDontSee('js/slideshow.js', false);

        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect($this->urlOf($this->album));
        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('id="slideshow" role="dialog" aria-modal="true" tabindex="-1"', false);

        $this->flushSession();
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();

        $this->post($this->urlOf($this->album), ['password' => 'laikinas'])->assertRedirect($this->urlOf($this->album));
        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('id="slideshow" role="dialog" aria-modal="true" tabindex="-1"', false);

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->get($this->urlOf($this->album))
            ->assertForbidden()
            ->assertDontSee('id="slideshow"', false);

        $this->album->forceFill(['access_mode' => AccessMode::Open, 'blocked_at' => now(), 'blocked_reason' => 'Test'])->save();
        $this->get($this->urlOf($this->album))
            ->assertStatus(451)
            ->assertDontSee('id="slideshow"', false);
    }

    public function test_english_guest_locale_translates_slideshow_labels_and_script_config(): void
    {
        $this->ready('Ceremonija/a.jpg');

        $this->withCookie(GuestLocale::cookieName(), 'en')
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSeeText(__('ftdsk.gallery.slideshow.start', [], 'en'))
            ->assertSeeText(__('ftdsk.gallery.slideshow.close', [], 'en'))
            ->assertSeeText(__('ftdsk.gallery.slideshow.pause', [], 'en'))
            ->assertSeeText(__('ftdsk.gallery.slideshow.all', [], 'en'))
            ->assertSeeText(__('ftdsk.gallery.slideshow.section', [], 'en'))
            ->assertSee('"play":"Play"', false)
            ->assertSee('"pause":"Pause"', false)
            ->assertSee('"error":"Could not load the photo."', false);
    }
}
