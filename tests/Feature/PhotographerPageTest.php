<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Http\GuestLocale;
use App\Support\Subdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Fotografo puslapis <vardas>.ftd.sk (arba /{vardas}): vizitinė kortelė iš profilio, be albumų. Šaknis testuose –
 * localhost, todėl subdomenas – jonas.localhost.
 */
class PhotographerPageTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const SUB = 'http://jonas.localhost/';

    private const PATH = 'http://localhost/jonas';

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

    /** @return array<string, array{string}> */
    public static function addresses(): array
    {
        return ['subdomain' => [self::SUB], 'path' => [self::PATH]];
    }

    private function fill(): void
    {
        $this->account->forceFill([
            'display_name' => 'Ona Žėrutė',
            'website_url' => 'https://www.zerute.lt/apie',
            'instagram' => 'ona.foto',
            'booking_url' => 'https://zerute.lt/uzsakymas',
        ])->save();
    }

    #[DataProvider('addresses')]
    public function test_a_filled_profile_is_a_page_with_the_name_the_links_and_the_report_link(string $url): void
    {
        $this->fill();

        $this->asNewBrowser()->get($url)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('<meta property="og:title" content="Ona Žėrutė">', false)
            ->assertSee('<meta property="og:url" content="', false)
            ->assertDontSee('og:image', false)
            ->assertSeeInOrder([
                '<h1 class="gallery__author">Ona Žėrutė</h1>',
                'href="https://www.zerute.lt/apie" rel="noreferrer nofollow">zerute.lt</a>',
                'href="https://www.instagram.com/ona.foto/" rel="noreferrer nofollow">Instagram: @ona.foto</a>',
                'class="button" href="https://zerute.lt/uzsakymas" rel="noreferrer nofollow">Užsisakyti fotosesiją</a>',
                'gallery__signature',
                '/pranesti?url=',
            ], false);
    }

    public function test_the_address_of_the_page_follows_the_way_the_guest_came(): void
    {
        $this->fill();

        foreach ([self::SUB => Subdomains::url('jonas'), self::PATH => rtrim((string) config('app.url'), '/').'/jonas'] as $opened => $address) {
            $this->get($opened)
                ->assertSee('<meta property="og:url" content="'.$address.'">', false)
                ->assertSee('/pranesti?url='.rawurlencode($address), false);
        }
    }

    public function test_with_the_name_only_there_are_no_links_and_no_button(): void
    {
        $this->account->forceFill(['display_name' => 'Ona'])->save();

        $this->get(self::SUB)
            ->assertOk()
            ->assertDontSee('gallery__links', false)
            ->assertDontSee('class="button"', false);
    }

    #[DataProvider('addresses')]
    public function test_without_a_name_there_is_no_page(string $url): void
    {
        $this->account->forceFill(['website_url' => 'https://zerute.lt', 'instagram' => 'ona'])->save();

        $this->get($url)->assertNotFound();
    }

    public function test_an_unknown_or_refused_address_is_a_404(): void
    {
        $this->fill();

        $this->get('http://petras.localhost/')->assertNotFound();
        $this->get('http://localhost/petras')->assertNotFound();

        $this->account->forceFill(['slug' => 'admin'])->save();
        $this->get('http://admin.localhost/')->assertNotFound();
    }

    public function test_the_page_shows_no_albums_no_dates_and_no_email(): void
    {
        $this->fill();
        $this->ready('a.jpg');
        $open = $this->album;
        $locked = $this->publishedAlbum('Slaptos krikštynos');
        $locked->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('labas123')])->save();
        $closed = $this->publishedAlbum('Uždaras gimtadienis');
        $closed->forceFill(['access_mode' => AccessMode::Closed])->save();
        foreach ([$open, $locked, $closed] as $album) {
            $album->forceFill(['shot_on' => '2031-07-19'])->save();
        }

        $response = $this->asNewBrowser()->get(self::SUB)->assertOk();

        foreach ([$open, $locked, $closed] as $album) {
            $response->assertDontSee($album->title)->assertDontSee($album->slug)->assertDontSee($album->id);
        }
        $response->assertDontSee('jonas@example.com');
        // Galerija fotosesijos datą rodo kaip Y-m-d.
        $response->assertDontSee('2031');
    }

    public function test_only_the_account_is_looked_up(): void
    {
        $this->fill();
        $this->asNewBrowser();
        DB::enableQueryLog();

        $this->get(self::SUB)->assertOk();

        $queries = array_column(DB::getQueryLog(), 'query');
        $this->assertCount(1, $queries, implode("\n", $queries));
        $this->assertStringContainsString('"accounts"', $queries[0]);
    }

    public function test_a_foreign_scheme_that_got_into_the_database_is_never_printed(): void
    {
        $this->account->forceFill(['display_name' => 'Ona', 'website_url' => 'javascript:alert(1)', 'booking_url' => 'data:text/html,x'])->save();

        $this->get(self::SUB)->assertOk()->assertDontSee('javascript:', false)->assertDontSee('data:text', false);
    }

    /** @return array<string, array{string, string}> */
    public static function returns(): array
    {
        return ['subdomain' => [self::SUB, '/'], 'path' => [self::PATH, '/jonas']];
    }

    #[DataProvider('returns')]
    public function test_the_language_switcher_returns_to_the_same_page(string $url, string $return): void
    {
        $this->fill();
        $switcher = ($return === '/' ? self::SUB : 'http://localhost/').'_locale';

        $this->get($url)->assertSee('name="return" value="'.$return.'"', false);
        $this->post($switcher, ['locale' => 'en', 'return' => $return])
            ->assertRedirect(rtrim($url, '/'))
            ->assertCookie(GuestLocale::cookieName(), 'en');

        $this->withCookie(GuestLocale::cookieName(), 'en')->get($url)->assertSee('<html lang="en"', false);
    }

    public function test_the_profile_links_to_the_page_once_the_name_is_filled_in(): void
    {
        $path = rtrim((string) config('app.url'), '/').'/jonas';

        $this->asDevice($this->ownerDevice)->get(route('app.profile'))
            ->assertSee('fotografo puslapyje')
            ->assertDontSee('href="'.$path.'"', false);

        $this->account->forceFill(['display_name' => 'Ona'])->save();

        $this->asDevice($this->ownerDevice)->get(route('app.profile'))
            ->assertSee('<a class="link" href="'.$path.'">localhost/jonas</a>', false);

        config(['ftdsk.subdomains.links' => true]);

        $this->asDevice($this->ownerDevice)->get(route('app.profile'))
            ->assertSee('<a class="link" href="'.Subdomains::url('jonas').'">jonas.localhost</a>', false);
    }
}
