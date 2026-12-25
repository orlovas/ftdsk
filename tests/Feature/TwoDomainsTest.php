<?php

namespace Tests\Feature;

use App\Jobs\SendLoginLink;
use App\Mail\LoginLink;
use App\Reports\ReportTarget;
use App\Services\PaymentGateway;
use App\Support\GalleryLinks;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakePaymentGateway;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Du domenai: ftdsk.com (APP_URL) – pagrindinis, ftd.sk (FTDSK_ROOT_DOMAIN) – galerijoms. Šaknis įrašoma prieš
 * įkeliant programą: subdomenų maršrutas sudaromas iš konfigūracijos jau įkėlimo metu.
 */
class TwoDomainsTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const MAIN = 'https://ftdsk.com';

    public function createApplication(): Application
    {
        /** @var Application $app */
        $app = require Application::inferBasePath().'/bootstrap/app.php';

        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $app->make('config')->set([
                'app.url' => self::MAIN,
                'ftdsk.subdomains.root' => 'ftd.sk',
                'ftdsk.subdomains.links' => true,
            ]);
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->asNewBrowser();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: string}>
     */
    public static function redirects(): array
    {
        return [
            'a name on the short domain' => ['https://ftd.sk/jonas', 302, 'https://jonas.ftd.sk/'],
            'a gallery on the short domain' => ['https://ftd.sk/jonas/galerija', 302, 'https://jonas.ftd.sk/galerija'],
            'the query stays as written' => ['https://ftd.sk/jonas/galerija/zip?size=web&a=1', 302, 'https://jonas.ftd.sk/galerija/zip?size=web&a=1'],
            'a gallery on the main domain' => ['https://ftdsk.com/jonas/galerija', 302, 'https://jonas.ftd.sk/galerija'],
            'a name on the main domain' => ['https://ftdsk.com/jonas?x=1', 302, 'https://jonas.ftd.sk/?x=1'],
            'the landing page' => ['https://ftd.sk/', 301, 'https://ftdsk.com/'],
            'the English landing page' => ['https://ftd.sk/en', 301, 'https://ftdsk.com/en'],
            'login' => ['https://ftd.sk/login', 301, 'https://ftdsk.com/login'],
            'the cabinet' => ['https://ftd.sk/app/profile', 301, 'https://ftdsk.com/app/profile'],
            'admin' => ['https://ftd.sk/admin/login', 301, 'https://ftdsk.com/admin/login'],
            'registration with a query' => ['https://ftd.sk/registracija?ref=ona', 301, 'https://ftdsk.com/registracija?ref=ona'],
            'a file name is not a photographer' => ['https://ftd.sk/robots.txt', 301, 'https://ftdsk.com/robots.txt'],
            'too short for a name' => ['https://ftd.sk/ab/x', 301, 'https://ftdsk.com/ab/x'],
            'a protocol-relative path stays on our host' => ['https://ftd.sk//evil.test', 301, 'https://ftdsk.com//evil.test'],
        ];
    }

    #[DataProvider('redirects')]
    public function test_each_address_goes_where_the_table_says(string $url, int $status, string $location): void
    {
        foreach (['get', 'head'] as $method) {
            $response = $this->call($method, $url);

            $response->assertStatus($status);
            $this->assertSame($location, $response->headers->get('Location'));
            $response->assertHeader('Permissions-Policy');
            $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        }
    }

    public function test_tokens_and_forms_do_not_travel_through_the_short_domain(): void
    {
        foreach ([['post', 'https://ftd.sk/login'], ['post', 'https://ftd.sk/jonas/galerija'], ['put', 'https://ftd.sk/jonas'], ['delete', 'https://ftd.sk/app'], ['get', 'https://ftd.sk/api/v1/albums'], ['post', 'https://ftd.sk/api/stripe/webhook']] as [$method, $url]) {
            $response = $this->call($method, $url);

            $this->assertSame(404, $response->getStatusCode(), $method.' '.$url);
            $this->assertNull($response->headers->get('Location'), $url);
            $response->assertHeader('Permissions-Policy');
        }
    }

    public function test_a_method_override_header_does_not_turn_a_post_into_a_redirect(): void
    {
        $this->post('https://ftd.sk/login', [], ['X-HTTP-Method-Override' => 'GET'])->assertNotFound();
    }

    public function test_the_health_check_answers_on_both_domains(): void
    {
        $this->get('https://ftd.sk/up')->assertOk();
        $this->get('https://ftdsk.com/up')->assertOk();
    }

    public function test_the_main_domain_and_the_subdomain_serve_their_own_pages(): void
    {
        $slug = $this->album->slug;

        $this->get('https://ftdsk.com/login')->assertOk();
        $this->get('https://ftdsk.com/salygos')->assertOk();
        $this->get('https://jonas.ftd.sk/'.$slug)->assertOk()->assertSee('Vestuvės');
        $this->get('https://jonas.ftd.sk/login')->assertNotFound();
        // POST į seną galerijos adresą eina į programą kaip buvo: peradresuojami tik GET ir HEAD.
        $this->assertStringNotContainsString('jonas.ftd.sk', (string) $this->post('https://ftdsk.com/jonas/'.$slug, ['password' => 'x'])->headers->get('Location'));
    }

    public function test_with_subdomain_links_off_a_gallery_opens_on_the_main_domain(): void
    {
        config(['ftdsk.subdomains.links' => false]);
        $slug = $this->album->slug;

        $this->get('https://ftdsk.com/jonas/'.$slug)->assertOk()->assertSee('Vestuvės');
        $this->get('https://ftd.sk/jonas/'.$slug)->assertStatus(302)->assertRedirect('https://ftdsk.com/jonas/'.$slug);
    }

    public function test_a_foreign_host_header_never_becomes_the_target(): void
    {
        $this->assertStringStartsWith(
            'https://ftdsk.com/',
            (string) $this->get('https://ftd.sk/login', ['X-Forwarded-Host' => 'evil.test'])->headers->get('Location'),
        );
        $this->assertStringStartsWith(
            'https://jonas.ftd.sk/',
            (string) $this->get('https://ftd.sk/jonas', ['X-Forwarded-Host' => 'evil.test'])->headers->get('Location'),
        );
        // Serveris, kurio nepažįstame, nepadedamas niekur: tokios užklausos middleware neliečia.
        $this->assertNull($this->get('https://evil.test/login')->headers->get('Location'));
    }

    public function test_with_one_domain_nothing_is_redirected(): void
    {
        config(['ftdsk.subdomains.root' => null]);

        $this->get('https://ftdsk.com/jonas/'.$this->album->slug)->assertOk();
        $this->get('https://ftdsk.com/login')->assertOk();
    }

    public function test_the_login_letter_points_to_the_main_domain(): void
    {
        Mail::fake();

        $this->post('https://ftdsk.com/login', ['email' => 'jonas@example.com']);
        Queue::assertPushed(SendLoginLink::class, function (SendLoginLink $job): bool {
            app()->call([$job, 'handle']);

            return true;
        });

        Mail::assertSent(LoginLink::class, fn (LoginLink $mail): bool => str_contains($mail->render(), 'https://ftdsk.com/login/')
            && ! str_contains($mail->render(), '//ftd.sk'));
    }

    public function test_stripe_returns_to_the_main_domain(): void
    {
        config([
            'ftdsk.billing.enabled' => true,
            'ftdsk.billing.countries' => ['LT'],
            'ftdsk.billing.terms_version' => '2027-03-01',
            'ftdsk.billing.prices' => ['month' => ['normal' => 'price_m', 'invited' => 'price_m_inv'], 'year' => ['normal' => 'price_y', 'invited' => 'price_y_inv']],
        ]);
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $gateway);

        $this->asDevice($this->ownerDevice)->post('https://ftdsk.com/app/billing/checkout', [
            'buyer_type' => 'person', 'name' => 'Jonas Jonaitis', 'country' => 'LT', 'address' => 'Gedimino pr. 1, Vilnius',
            'interval' => 'month', 'terms' => '1', 'immediate_start' => '1',
        ])->assertRedirect(FakePaymentGateway::URL);

        $this->assertSame('https://ftdsk.com/app/billing/return', $gateway->requests[0]->successUrl);
        $this->assertSame('https://ftdsk.com/app/billing', $gateway->requests[0]->cancelUrl);
    }

    public function test_the_landing_page_names_the_main_domain_as_canonical(): void
    {
        config(['ftdsk.landing.enabled' => true]);

        $this->get('https://ftdsk.com/')->assertOk()->assertSee('<link rel="canonical" href="https://ftdsk.com">', false);
    }

    public function test_the_report_link_of_a_gallery_points_to_the_main_domain(): void
    {
        $address = 'https://jonas.ftd.sk/'.$this->album->slug;

        $this->get($address)->assertOk()->assertSee('href="'.e('https://ftdsk.com'.route('report', ['url' => $address], false)).'"', false);
    }

    public function test_the_report_form_recognizes_the_short_domain(): void
    {
        $photo = $this->ready('a.jpg');
        $slug = $this->album->slug;

        foreach (['https://ftd.sk/jonas/'.$slug.'/'.$photo->id, 'ftd.sk/jonas/'.$slug.'/'.$photo->id.'?utm=1', 'https://www.ftd.sk/jonas/'.$slug.'/'.$photo->id] as $address) {
            $found = ReportTarget::resolve(ReportTarget::normalize($address));

            $this->assertSame([$this->album->id, $photo->id], [$found['album_id'], $found['photo_id']], $address);
            $this->assertTrue(ReportTarget::pointsHere(ReportTarget::normalize($address)), $address);
            $this->assertStringNotContainsString('?', ReportTarget::normalize($address));
        }

        $this->assertFalse(ReportTarget::pointsHere('https://ftd.sk.evil.test/jonas/'.$slug));
    }

    public function test_address_hints_show_the_subdomain_form_while_subdomain_links_are_on(): void
    {
        $this->get('https://ftdsk.com/registracija')->assertOk()->assertSee('adresas.ftd.sk/…')->assertDontSee('ftdsk.com/adresas');
        $this->asDevice($this->ownerDevice)->get('https://ftdsk.com/app/address')->assertOk()->assertSee('adresas.ftd.sk/…')->assertSee('<strong>jonas.ftd.sk</strong>', false);

        config(['ftdsk.subdomains.links' => false]);

        $this->asNewBrowser()->get('https://ftdsk.com/registracija')->assertOk()->assertSee('ftdsk.com/adresas/…')->assertDontSee('adresas.ftd.sk');
        $this->asDevice($this->ownerDevice)->get('https://ftdsk.com/app/address')->assertOk()->assertSee('ftdsk.com/adresas/…')->assertSee('<strong>ftdsk.com/jonas</strong>', false);
    }

    public function test_an_address_the_slug_policy_refuses_is_written_in_the_path_form(): void
    {
        $this->assertSame('ftdsk.com/seb', GalleryLinks::written('seb'));
        $this->assertSame('jonas.ftd.sk', GalleryLinks::written('jonas'));
    }

    /** @return array<string, array{bool, array<string, string>, string}> */
    public static function smokeAddresses(): array
    {
        return [
            'subdomain' => [true, [], 'https://smoke-\d{12}\.ftd\.sk'],
            'path, other --url' => [false, ['--url' => 'http://localhost:8000'], 'http://localhost:8000/smoke-\d{12}'],
        ];
    }

    /** @param array<string, string> $options */
    #[DataProvider('smokeAddresses')]
    public function test_the_smoke_check_opens_the_gallery_and_its_files_at_the_address_it_shares(bool $links, array $options, string $gallery): void
    {
        config(['ftdsk.subdomains.links' => $links]);
        $this->album->forceFill(['published_at' => now()])->save();

        foreach (['a', 'b', 'c'] as $name) {
            $this->ready('smoke-'.$name.'.jpg');
        }

        $gallery = '~^'.$gallery.'/'.$this->album->slug;
        $origin = $links ? '~^https://smoke-\d{12}\.ftd\.sk' : '~^http://localhost:8000';
        $uploaded = [];
        Http::fake(function (Request $request) use (&$uploaded) {
            $url = $request->url();

            if ($request->method() === 'PUT') {
                $uploaded[] = $request->body();
            }

            return match (true) {
                str_ends_with($url, '/app/albums/new'), str_contains($url, '/invite/') => Http::response('<input name="_token" value="t">'),
                str_ends_with($url, '/app/albums') => Http::response(['id' => $this->album->id]),
                str_ends_with($url, '/uploads') => Http::response(['files' => array_fill(0, 3, ['photo' => 'x', 'url' => 'https://bucket.test/o'])]),
                str_ends_with($url, '/uploaded') => Http::response(['stored' => true]),
                str_ends_with($url, '/_previews/a.jpg') => Http::response('jpg', 200, ['Content-Type' => 'image/jpeg']),
                str_ends_with($url, '/download') => Http::response($uploaded[0] ?? ''),
                str_ends_with($url, '/'.$this->album->slug) => Http::response('<img class="x" src="/_previews/a.jpg">'),
                default => Http::response('ok'),
            };
        });

        $this->artisan('ftdsk:smoke', $options)->assertExitCode(0);

        foreach ([$gallery.'\z~', $origin.'/_previews/a\.jpg\z~', $gallery.'/\w{26}/download\z~'] as $expected) {
            Http::assertSent(fn (Request $request): bool => preg_match($expected, $request->url()) === 1);
        }
    }
}
