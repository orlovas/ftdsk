<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\GuestEmailAsk;
use App\Http\GuestLocale;
use App\Models\Photo;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Viešosios galerijos širdelių sąsaja (docs/favorites.md): žymėjimo mygtukai, JSON konfigūracija be inline
 * scenarijų, laikinas slaptažodis, kalba ir išjungtas režimas, kai $favorites === null.
 */
class GalleryFavoritesUiTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $first;

    private Photo $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->first = $this->ready('a.jpg');
        $this->second = $this->ready('b.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_gallery_grid_renders_heart_buttons_and_csp_safe_config(): void
    {
        $response = $this->get($this->urlOf($this->album))->assertOk();
        $html = $response->getContent();

        $response->assertSee('id="favorites-config"', false)
            ->assertSee('js/favorites.js', false)
            ->assertSee('data-heart="'.$this->first->id.'"', false)
            ->assertSee('data-heart="'.$this->second->id.'"', false)
            ->assertSee('id="favorites-dialog"', false)
            ->assertSee('id="favorites-email"', false);

        $config = $this->extractJsonScript($html, 'favorites-config');
        $this->assertSame('action', $config['ask']);
        $this->assertSame('grid', $config['page']);
        $this->assertIsString($config['csrf']);
        $this->assertNotSame('', $config['csrf']);
        $this->assertStringContainsString('{photo}', $config['urls']['mark']);
        $this->assertArrayHasKey('state', $config['urls']);
        $this->assertArrayHasKey('guest', $config['urls']);
        $this->assertArrayHasKey('submit', $config['urls']);

        $this->assertHasNoInlineScripts($html);
        $this->assertSame(0, preg_match('/\bclass="heart"[^>]*\sstyle=/', $html));
        $this->assertSame(0, preg_match('/\bid="favorites-[^"]*"[^>]*\sstyle=/', $html));
    }

    public function test_photo_page_renders_heart_button_and_config(): void
    {
        $response = $this->get($this->photoUrlOf($this->first))->assertOk();
        $html = $response->getContent();

        $response->assertSee('id="favorites-config"', false)
            ->assertSee('js/favorites.js', false)
            ->assertSee('data-heart="'.$this->first->id.'"', false);

        $config = $this->extractJsonScript($html, 'favorites-config');
        $this->assertSame('photo', $config['page']);
        $this->assertHasNoInlineScripts($html);
    }

    public function test_entry_email_ask_mode_is_exposed_in_config(): void
    {
        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Entry])->save();

        $html = $this->get($this->urlOf($this->album))->assertOk()->getContent();
        $config = $this->extractJsonScript($html, 'favorites-config');

        $this->assertSame('entry', $config['ask']);
    }

    public function test_temporary_password_shows_hearts_but_keeps_downloads_closed(): void
    {
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();

        $this->post($this->urlOf($this->album), ['password' => 'laikinas'])->assertRedirect();

        $this->get($this->urlOf($this->album))->assertOk()
            ->assertSee('data-heart="'.$this->first->id.'"', false)
            ->assertDontSee(__('ftdsk.gallery.zip.download'));

        $this->get($this->photoUrlOf($this->first))->assertOk()
            ->assertSee('data-heart="'.$this->first->id.'"', false)
            ->assertDontSee('id="photo-save"', false)
            ->assertDontSee(__('ftdsk.gallery.save_web'));
    }

    public function test_guest_locale_cookie_switches_favorites_texts(): void
    {
        $otherLocale = Locales::other(Locales::default());

        $html = $this->withCookie(GuestLocale::cookieName(), $otherLocale)
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->getContent();

        $config = $this->extractJsonScript($html, 'favorites-config');
        $expected = __('guests.gallery', [], $otherLocale);

        $this->assertSame($expected['email_title'], $config['texts']['email_title']);
        $this->assertSame($expected['mark'], $config['texts']['mark']);
        $this->assertStringContainsString($expected['email_title'], $html);
    }

    public function test_guest_gallery_translations_match_keys_and_placeholders(): void
    {
        /** @var array<string, string> $lt */
        $lt = __('guests.gallery', [], 'lt');
        /** @var array<string, string> $en */
        $en = __('guests.gallery', [], 'en');

        $ltKeys = array_keys($lt);
        $enKeys = array_keys($en);
        sort($ltKeys);
        sort($enKeys);

        $this->assertSame($ltKeys, $enKeys);

        foreach ($lt as $key => $value) {
            $this->assertNotSame('', trim($en[$key]), "Empty en translation for guests.gallery.{$key}");
            preg_match_all('/:[a-z_]+/', $value, $ltVars);
            preg_match_all('/:[a-z_]+/', $en[$key], $enVars);
            $a = array_values(array_unique($ltVars[0]));
            $b = array_values(array_unique($enVars[0]));
            sort($a);
            sort($b);
            $this->assertSame($a, $b, "Placeholder mismatch for guests.gallery.{$key}");
        }
    }

    public function test_views_omit_hearts_and_script_when_favorites_is_null(): void
    {
        $tile = [
            'id' => $this->first->id,
            'url' => '/jonas/'.$this->album->slug.'/'.$this->first->id,
            'thumb' => '/thumb.jpg',
            'view' => '/view.jpg',
            'width' => 600,
            'height' => 400,
            'style' => '--ratio: 1.5',
            'section' => '',
            'seq' => 1,
            'web' => false,
            'color' => null,
        ];
        $author = ['name' => null, 'website' => null, 'website_label' => null, 'instagram' => null, 'instagram_url' => null, 'booking' => null];

        $gridHtml = view('gallery.show', [
            'album' => $this->album,
            'photographer' => 'jonas',
            'author' => $author,
            'cover' => $tile,
            'tiles' => collect([$tile]),
            'anchors' => [],
            'zip' => null,
            'favorites' => null,
        ])->render();

        $photoHtml = view('gallery.photo', [
            'album' => $this->album,
            'tile' => $tile,
            'number' => 1,
            'count' => 1,
            'previous' => null,
            'next' => null,
            'back' => '/jonas/'.$this->album->slug,
            'download' => null,
            'webSize' => null,
            'favorites' => null,
            'script' => [],
        ])->render();

        foreach ([$gridHtml, $photoHtml] as $html) {
            $this->assertStringNotContainsString('data-heart', $html);
            $this->assertStringNotContainsString('favorites-config', $html);
            $this->assertStringNotContainsString('favorites-dialog', $html);
            $this->assertStringNotContainsString('js/favorites.js', $html);
            $this->assertStringNotContainsString('favorites-filter', $html);
            $this->assertStringNotContainsString('favorites-submit', $html);
            $this->assertStringNotContainsString('favorites-list', $html);
        }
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
