<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Http\GuestLocale;
use App\Support\Subdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Svečio puslapių poraštė: linija, kalba ir tema, „ftdsk“ ir, kur yra apie ką, „Pranešti“; ir paaiškinimas po el. pašto
 * lauku. Fotografo blokas – GalleryAuthorTest, perjungiklio vieta – ThemeTest.
 */
class GalleryFooterTest extends TestCase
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

    #[DataProvider('locales')]
    public function test_the_gallery_password_pin_closed_and_blocked_pages_end_with_the_same_block(string $locale, string $report): void
    {
        $this->withCookie(GuestLocale::cookieName(), $locale);
        $url = $this->urlOf($this->album);
        $check = function (string $page, bool $reports, int $status = 200) use ($report): void {
            $html = (string) $this->get($page)->assertStatus($status)->getContent();
            $this->assertSame(['ftdsk', ...($reports ? [$report] : [])], $this->bottomLinks($html), $page);
            // „Pranešti“ – tik poraštėje, ne dar kartą puslapio viduryje.
            $this->assertSame($reports ? 1 : 0, substr_count($html, '>'.$report.'</a>'), $page);
        };

        $check($url, true); // tuščia galerija
        $this->ready('a.jpg');
        $check($url, true);

        $this->album->forceFill(['download_pin_encrypted' => '0427'])->save();
        $check($url.'/pin?for=zip', false);

        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $check($url, true);

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $check($url, true, 403);

        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Priežastis.'])->save();
        $check($url, false, 451);
    }

    /** @return array<string, array{string, string}> */
    public static function locales(): array
    {
        return ['lt' => ['lt', 'Pranešti'], 'en' => ['en', 'Report']];
    }

    public function test_the_brand_leads_to_the_main_address_even_from_a_subdomain(): void
    {
        $this->ready('a.jpg');
        $link = '<a class="link" href="'.config('app.url').'">ftdsk</a>';

        $this->get($this->urlOf($this->album))->assertOk()->assertSee($link, false);
        $this->get(Subdomains::url('jonas', $this->album->slug))->assertOk()->assertSee($link, false);
    }

    public function test_the_zip_page_keeps_only_the_language_and_the_theme(): void
    {
        $this->ready('a.jpg');

        $this->get($this->urlOf($this->album).'/zip')->assertOk()
            ->assertSee('gallery__switches', false)
            ->assertDontSee('gallery__bottom', false)
            ->assertDontSee('gallery__signature', false);
    }

    #[DataProvider('notes')]
    public function test_both_email_windows_say_who_sees_the_address_and_name_the_policy_only_when_it_exists(string $locale, string $text, string $more): void
    {
        $pages = [$this->urlOf($this->album), $this->photoUrlOf($this->ready('a.jpg'))];
        $this->album->forceFill(['download_pin_encrypted' => '0427'])->save();
        $this->withCookie(GuestLocale::cookieName(), $locale);

        foreach ($pages as $page) {
            $this->assertSame([$text.' '.$more, $text.' '.$more], $this->shownNotes($page));
        }
        $this->get($this->urlOf($this->album))->assertSee('<a href="'.rtrim((string) config('app.url'), '/').'/privatumas" target="_blank" rel="noopener">', false);

        // Kai legal.privacy rakto dar nėra (nei aktyvioje, nei atsarginėje kalboje), nuoroda į politiką nerodoma.
        $translator = $this->app->make('translator');
        $loadedProperty = new \ReflectionProperty($translator, 'loaded');
        /** @var array<string, array<string, array<string, array<string, mixed>>>> $loaded */
        $loaded = $loadedProperty->getValue($translator);
        $fallback = (string) config('app.fallback_locale');
        foreach (array_unique([$locale, $fallback]) as $checkedLocale) {
            $loaded['*']['legal'][$checkedLocale] = (array) trans('legal', [], $checkedLocale);
            unset($loaded['*']['legal'][$checkedLocale]['privacy']);
        }
        $translator->setLoaded($loaded);
        $this->assertFalse(Lang::has('legal.privacy', $locale));
        foreach ($pages as $page) {
            $this->assertSame([$text, $text], $this->shownNotes($page));
        }
    }

    /** @return array<string, array{string, string, string}> */
    public static function notes(): array
    {
        return [
            // Žodis žodin iš duomenų tvarkymo sutarties (6.2 p.).
            'lt' => ['lt', 'Tavo el. paštą matys tik šios galerijos fotografas. ftdsk jo nenaudoja kitiems tikslams ir laiškų tau nesiunčia.', 'Daugiau – privatumo politikoje.'],
            'en' => ['en', "Only this gallery's photographer will see your email. ftdsk does not use it for anything else and does not send you emails.", 'More in the privacy policy.'],
        ];
    }

    public function test_the_window_titles_use_the_heading_font(): void
    {
        $this->ready('a.jpg');

        foreach (['favorites-dialog-title', 'favorites-submit-title'] as $id) {
            $this->get($this->urlOf($this->album))->assertSee('<h2 class="dialog__title display-font" id="'.$id.'">', false);
        }
    }

    /** @return list<string> */
    private function bottomLinks(string $html): array
    {
        $this->assertSame(1, preg_match('#<div class="gallery__bottom">.*?<div class="gallery__switches">.*?<div class="gallery__legal">(.*?)</div>#s', $html, $found));
        preg_match_all('#<a class="link"[^>]*>([^<]+)</a>#', $found[1], $links);

        return $links[1];
    }

    /**
     * Paaiškinimai puslapio languose: po el. pašto lauku širdelių ir PIN languose.
     *
     * @return list<string>
     */
    private function shownNotes(string $page): array
    {
        $html = (string) $this->get($page)->assertOk()->getContent();
        preg_match_all('#id="(?:favorites-email-input|pin-email-input)"[^>]*>\s*(?:</div>\s*)?<p class="muted small" id="(?:favorites|pin)-email-note">(.*?)</p>#s', $html, $found);

        return array_map(fn (string $note): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($note), ENT_QUOTES))), $found[1]);
    }
}
