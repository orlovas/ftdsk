<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\GuestEmailAsk;
use App\Enums\Plan;
use App\Http\GuestLocale;
use App\Models\Photo;
use App\Services\RawTransitions;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * „El. paštas prieš atsisiuntimą“ sąsaja (docs/favorites.md): flash kelias į JSON konfigūraciją,
 * svečio RAW puslapis su el. pašto langu ir kalbų palaikymas be inline scenarijų ir stilių.
 */
class GalleryDownloadEmailUiTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->ready('a.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_flash_guest_email_required_is_exposed_in_favorites_config(): void
    {
        $html = $this->withSession(['guest_email_required' => '/jonas/'.$this->album->slug.'/zip?size=web'])
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->getContent();

        $config = $this->extractJsonScript($html, 'favorites-config');

        $this->assertSame('/jonas/'.$this->album->slug.'/zip?size=web', $config['afterEmail']);
        $this->assertSame(__('guests.gallery.download_email_lead'), $config['texts']['download_email_lead']);
        $this->assertHasNoInlineScripts($html);
        $this->assertSame(0, preg_match('/\bid="favorites-[^"]*"[^>]*\sstyle=/', $html));
    }

    public function test_download_ask_offered_is_enabled_in_config(): void
    {
        $this->assertTrue(config('ftdsk.favorites.download_ask_offered'));
    }

    public function test_photographer_can_choose_download_mode_by_default_and_sees_it_on_guests_page(): void
    {
        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Action])->save();

        $this->asDevice($this->ownerDevice)
            ->post(route('app.albums.guests.ask', ['album' => $this->album->id]), ['ask' => 'download'])
            ->assertSessionHasNoErrors();

        $this->assertSame(GuestEmailAsk::Download, $this->album->refresh()->guest_email_ask);

        $this->asDevice($this->ownerDevice)
            ->get(route('app.albums.guests', ['album' => $this->album->id]))
            ->assertOk()
            ->assertSee(__('guests.ask.download'))
            ->assertSee('value="download" checked', false);
    }

    public function test_guest_raw_page_includes_favorites_dialog_and_script(): void
    {
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $this->album->forceFill([
            'raw_for_guests' => true,
            'guest_email_ask' => GuestEmailAsk::Download,
            'access_mode' => AccessMode::Password,
            'password_hash' => Hash::make('slaptas'),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $raws = app(RawTransitions::class);
        $raw = $raws->startUpload($this->album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($raw->original_key, 500);
        $raws->markVerified($raws->confirmUpload($raw), str_repeat('a', 64));

        $this->postJson(route('gallery.favorites.guest', ['photographer' => 'jonas', 'gallery' => $this->album->slug]), [
            'email' => 'ona@example.test',
        ])->assertOk();

        $response = $this->get(route('gallery.raw', ['photographer' => 'jonas', 'gallery' => $this->album->slug]))->assertOk();
        $html = $response->getContent();

        $response->assertSee('id="favorites-dialog"', false)
            ->assertSee('id="favorites-bar"', false)
            ->assertSee('js/favorites.js', false);

        $config = $this->extractJsonScript($html, 'favorites-config');
        $this->assertSame('raw', $config['page']);
        $this->assertSame('download', $config['ask']);
        $this->assertNull($config['afterEmail']);
        $this->assertStringEndsWith('/favorites', $config['urls']['state']);
        $this->assertStringEndsWith('/favorites/guest', $config['urls']['guest']);
        $this->assertStringEndsWith('/favorites/submit', $config['urls']['submit']);
        $this->assertStringEndsWith('/favorites/{photo}', $config['urls']['mark']);
        $this->assertHasNoInlineScripts($html);
        $this->assertSame(0, preg_match('/\bid="favorites-[^"]*"[^>]*\sstyle=/', $html));
    }

    public function test_photo_page_ignores_flash_after_email(): void
    {
        $photo = $this->album->photos()->firstOrFail();

        $html = $this->withSession(['guest_email_required' => '/jonas/'.$this->album->slug.'/zip'])
            ->get($this->photoUrlOf($photo))
            ->assertOk()
            ->getContent();

        $config = $this->extractJsonScript($html, 'favorites-config');
        $this->assertSame('photo', $config['page']);
        $this->assertNull($config['afterEmail']);
    }

    public function test_empty_gallery_with_raw_files_renders_email_dialog_and_flash_after_email(): void
    {
        Photo::query()->update(['deleted_at' => now()]);
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $this->album->forceFill([
            'raw_for_guests' => true,
            'guest_email_ask' => GuestEmailAsk::Download,
            'access_mode' => AccessMode::Password,
            'password_hash' => Hash::make('slaptas'),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $raws = app(RawTransitions::class);
        $raw = $raws->startUpload($this->album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($raw->original_key, 500);
        $raws->markVerified($raws->confirmUpload($raw), str_repeat('a', 64));

        $rawPath = '/jonas/'.$this->album->slug.'/raw';
        $redirect = $this->get(route('gallery.raw', ['photographer' => 'jonas', 'gallery' => $this->album->slug]))
            ->assertRedirect($this->urlOf($this->album))
            ->assertSessionHas('guest_email_required', $rawPath);

        $response = $this->get((string) $redirect->headers->get('Location'))->assertOk();
        $html = $response->getContent();

        $response->assertSee('gallery__empty', false)
            ->assertSee('id="favorites-dialog"', false)
            ->assertSee('id="favorites-bar"', false)
            ->assertSee('js/favorites.js', false)
            ->assertDontSee('id="favorites-submit-dialog"', false);

        $config = $this->extractJsonScript($html, 'favorites-config');
        $this->assertSame('empty', $config['page']);
        $this->assertSame($rawPath, $config['afterEmail']);
        $this->assertHasNoInlineScripts($html);
        $this->assertSame(0, preg_match('/\bid="favorites-[^"]*"[^>]*\sstyle=/', $html));
    }

    public function test_empty_gallery_without_flash_omits_favorites_markup_even_in_entry_mode(): void
    {
        Photo::query()->update(['deleted_at' => now()]);
        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Entry])->save();

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('gallery__empty', false)
            ->assertDontSee('favorites-dialog', false)
            ->assertDontSee('favorites-bar', false)
            ->assertDontSee('js/favorites.js', false);
    }

    public function test_guest_locale_switches_download_email_lead(): void
    {
        $otherLocale = Locales::other(Locales::default());
        $expected = __('guests.gallery', [], $otherLocale);

        $html = $this->withCookie(GuestLocale::cookieName(), $otherLocale)
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->getContent();

        $config = $this->extractJsonScript($html, 'favorites-config');
        $this->assertSame($expected['download_email_lead'], $config['texts']['download_email_lead']);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonScript(string $html, string $id): array
    {
        $matched = preg_match('/<script\s+type="application\/json"\s+id="'.preg_quote($id, '/').'">(.*?)<\/script>/s', $html, $found);
        $this->assertSame(1, $matched, "Missing JSON script #{$id}");

        $decoded = json_decode($found[1], true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function assertHasNoInlineScripts(string $html): void
    {
        preg_match_all('/<script\b([^>]*)>/i', $html, $matches);
        foreach ($matches[1] as $attrs) {
            if (preg_match('/\bsrc\s*=/i', $attrs) === 1) {
                continue;
            }
            $this->assertMatchesRegularExpression('/\btype\s*=\s*"application\/json"/i', $attrs, 'Unexpected inline script without application/json.');
        }
    }
}
