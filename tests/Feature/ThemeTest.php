<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\Plan;
use App\Http\GuestLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Šviesi ir tamsi tema: kur įkeliamas theme.js ir kur stovi perjungiklis. Kaip jis veikia, tikrina naršyklė:
 * tests/browser/theme.mjs.
 */
class ThemeTest extends TestCase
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

    public function test_the_script_stands_in_the_head_before_the_styles_and_blocks_the_first_paint(): void
    {
        config(['ftdsk.landing.enabled' => true]);

        foreach (['layouts.app' => route('login'), 'layouts.gallery' => $this->urlOf($this->album), 'layouts.landing' => route('home')] as $layout => $url) {
            $this->assertScriptBeforeStyles((string) $this->get($url)->assertOk()->getContent(), $layout);
        }
    }

    #[DataProvider('locales')]
    public function test_pages_with_the_common_layout_have_one_switch_after_the_content(string $locale, string $label, string $light, string $dark): void
    {
        $this->withHeader('Accept-Language', $locale);

        foreach ([route('register'), route('report'), route('legal.terms')] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertSame([[$label, $light, $dark]], $this->switches($html), $url);
            $this->assertGreaterThan(strpos($html, '</main>'), strpos($html, 'data-theme-switch'), $url);
        }
    }

    public function test_the_cabinet_and_the_error_page_have_the_switch_too(): void
    {
        $this->assertCount(1, $this->switches((string) $this->get('/nera-tokio-puslapio')->assertNotFound()->getContent()));
        $this->assertCount(1, $this->switches((string) $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertOk()->getContent()));
    }

    #[DataProvider('locales')]
    public function test_the_landing_page_has_one_switch_in_the_footer(string $locale, string $label, string $light, string $dark): void
    {
        config(['ftdsk.landing.enabled' => true]);
        $html = (string) $this->get($locale === 'lt' ? '/' : '/'.$locale)->assertOk()->getContent();

        $this->assertSame([[$label, $light, $dark]], $this->switches($html));
        $this->assertGreaterThan(strpos($html, '<footer'), strpos($html, 'data-theme-switch'));
    }

    #[DataProvider('locales')]
    public function test_guest_pages_have_the_switch_next_to_the_language(string $locale, string $label, string $light, string $dark): void
    {
        $this->withCookie(GuestLocale::cookieName(), $locale);
        $url = $this->urlOf($this->album);
        $expected = [[$label, $light, $dark]];
        $check = function (string $page, int $status = 200) use ($expected): void {
            $html = (string) $this->get($page)->assertStatus($status)->getContent();
            $this->assertSame($expected, $this->switches($html), $page);
            $this->assertMatchesRegularExpression('#<div class="gallery__switches">\s*<form class="gallery__lang".*?</form>\s*<div class="theme"#s', $html);
        };

        $check($url); // tuščia galerija
        $this->ready('a.jpg');
        $check($url);
        $check($url.'/zip');

        $this->album->forceFill(['download_pin_encrypted' => '0427'])->save();
        $check($url.'/pin?for=zip');

        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $check($url);

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $check($url, 403);

        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Priežastis.'])->save();
        $check($url, 451);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function locales(): array
    {
        return ['lt' => ['lt', 'Tema', 'Šviesi', 'Tamsi'], 'en' => ['en', 'Theme', 'Light', 'Dark']];
    }

    public function test_the_photo_view_follows_the_theme_but_has_no_switch(): void
    {
        $html = (string) $this->get($this->photoUrlOf($this->ready('a.jpg')))->assertOk()->getContent();

        $this->assertSame([], $this->switches($html));
        $this->assertStringNotContainsString('data-theme-choice', $html);
        $this->assertScriptBeforeStyles($html, 'photo');
    }

    public function test_the_guest_raw_page_follows_the_theme_but_has_no_switch(): void
    {
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas'), 'raw_for_guests' => true])->save();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $html = (string) $this->get(route('gallery.raw', ['photographer' => 'jonas', 'gallery' => $this->album->slug]))->assertOk()->getContent();

        $this->assertSame([], $this->switches($html));
        $this->assertScriptBeforeStyles($html, 'raw');
    }

    /** Įprastas <script src>: be defer ir async naršyklė jo palaukia prieš piešdama, o prieš stilius – neblokuojamas jų. */
    private function assertScriptBeforeStyles(string $html, string $page): void
    {
        $script = strpos($html, '<script src="'.asset('js/theme.js').'"></script>');
        $styles = strpos($html, '<link rel="stylesheet" href="'.asset('css/ftdsk.css').'">');

        $this->assertIsInt($script, $page);
        $this->assertIsInt($styles, $page);
        $this->assertLessThan($styles, $script, $page);
        $this->assertLessThan(strpos($html, '</head>'), $styles, $page);
    }

    /**
     * Paslėpti perjungikliai: pavadinimas skaitytuvui ir abiejų mygtukų tekstai.
     *
     * @return list<list<string>>
     */
    private function switches(string $html): array
    {
        $button = fn (string $theme): string => '\s*<button class="link link--button theme__option" type="button" data-theme-choice="'.$theme.'" aria-pressed="false">([^<]+)</button>';
        preg_match_all('#<div class="theme" role="group" aria-label="([^"]+)" data-theme-switch hidden>'.$button('light').$button('dark').'\s*</div>#', $html, $found, PREG_SET_ORDER);
        $this->assertCount(substr_count($html, 'data-theme-switch'), $found);

        return array_map(fn (array $match): array => array_slice($match, 1), $found);
    }
}
