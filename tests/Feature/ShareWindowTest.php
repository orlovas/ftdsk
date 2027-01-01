<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Albumo ekrano langas „Bendrinti“: ką jis rodo ir kada jo nėra. Ką su juo daro share-window.js, tikrina
 * tests/browser/share.mjs, o JSON atsakymus – SharePanelJsonTest.
 */
class ShareWindowTest extends TestCase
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

    public function test_the_button_leads_to_the_access_page_without_the_script(): void
    {
        $this->ready('a.jpg');

        $this->screen()->assertOk()
            ->assertSee('href="'.route('app.albums.access', ['album' => $this->album->id]).'" data-pop-open="share"', false)
            ->assertSee('<script src="'.asset('js/share-window.js'), false);
    }

    /** Be šių kabliukų share-window.js tyliai nieko nedarytų. */
    public function test_the_window_carries_everything_the_script_looks_for(): void
    {
        $this->ready('a.jpg');

        $html = (string) $this->screen()->assertOk()->getContent();

        foreach ([
            'id="share"', 'data-share data-may-enter="1"', 'data-share-state', 'data-share-said', 'data-share-client',
            'id="share-window-url"', 'data-share-copy="share-window-url"', 'data-share-guest', 'id="share-window-message"', 'data-album-send',
            'data-share-form="access"', 'data-share-form="pin"', 'data-share-form="ask"', 'data-share-pin-switch',
            'data-share-for="password"', 'data-share-for="temporary"', 'data-share-kept="password"', 'data-share-kept="temporary"',
            'data-share-error="password"', 'data-share-error="temporary_password"', 'data-share-error="temporary_days"',
            'data-share-error="pin"', 'data-share-error="form"', 'data-share-access-state',
            'data-share-status', 'data-share-head', 'data-share-row="access"', 'data-share-row="pin" data-off=', 'data-share-row="ask"',
        ] as $hook) {
            $this->assertStringContainsString($hook, $html, $hook);
        }
    }

    public function test_the_saved_password_is_never_on_the_screen(): void
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slapta-gele-77')])->save();

        $html = (string) $this->screen()->assertOk()->assertSee(__('ftdsk.access.kept'))->getContent();

        $this->assertStringNotContainsString('slapta-gele-77', $html);
        $this->assertStringNotContainsString((string) $this->album->password_hash, $html);
    }

    public function test_the_other_pin_choices_are_carried_along(): void
    {
        $this->ready('a.jpg');
        $this->screen()->assertOk()->assertDontSee('name="pin_web_free"', false);

        $this->album->forceFill(['pin_web_free' => true])->save();
        $this->screen()->assertOk()->assertSee('name="pin_web_free" value="1"', false)->assertDontSee('name="pin_singles_free"', false);
    }

    public function test_an_unpublished_gallery_has_an_outline_button_and_no_client_text(): void
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['published_at' => null])->save();

        $this->screen()->assertOk()
            ->assertSee('class="button album__share button--outline"', false)
            ->assertSee(__('ftdsk.share.state.preparing'))
            ->assertSee('data-may-enter="0"', false);

        $this->album->forceFill(['published_at' => now()])->save();
        $this->screen()->assertOk()->assertSee('class="button album__share"', false)->assertSee('data-may-enter="1"', false);
    }

    public function test_a_blocked_gallery_has_neither_the_button_nor_the_window(): void
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['blocked_at' => now()])->save();

        $this->screen()->assertOk()->assertDontSee('data-pop-open="share"', false)->assertDontSee('data-share-form', false);
    }

    private function screen(): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->get(route('app.albums.photos', ['album' => $this->album->id]));
    }
}
