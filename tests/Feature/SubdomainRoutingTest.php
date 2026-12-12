<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Http\DeviceCookie;
use App\Http\GuestLocale;
use App\Models\Account;
use App\Providers\AppServiceProvider;
use App\Support\GalleryLinks;
use App\Support\Subdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * G4 + S4 (D-281, D-318): <vardas>.ftd.sk/<galerija> rodo tą pačią galeriją kaip ftd.sk/<vardas>/<galerija>; subdomene – tik
 * galerija; slapukai su „__Host-“. Šaknis testuose – localhost (APP_URL), todėl subdomenai – *.localhost.
 */
class SubdomainRoutingTest extends TestCase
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

    private function sub(string $label, string $path = ''): string
    {
        return 'http://'.$label.'.localhost/'.ltrim($path, '/');
    }

    public function test_the_root_is_the_app_url_host_and_a_label_is_what_stands_before_it(): void
    {
        $this->assertSame('localhost', Subdomains::root());
        $this->assertSame('jonas', Subdomains::label('jonas.localhost'));
        $this->assertSame('jonas', Subdomains::label('JONAS.localhost'));
        $this->assertNull(Subdomains::label('localhost'));
        $this->assertNull(Subdomains::label('jonas.localhost.evil.example'));
        $this->assertNull(Subdomains::label('evil-localhost'));
        $this->assertSame('a.b', Subdomains::label('a.b.localhost'));

        config(['ftdsk.subdomains.root' => 'ftd.sk']);
        $this->assertSame('ftd.sk', Subdomains::root());
        $this->assertSame('jonas', Subdomains::label('jonas.ftd.sk'));
    }

    public function test_the_subdomain_shows_the_same_gallery_as_the_old_path(): void
    {
        $photo = $this->ready('a.jpg');

        $this->get($this->urlOf($this->album))->assertOk()->assertSee('Vestuvės');
        $this->get($this->sub('jonas', $this->album->slug))->assertOk()->assertSee('Vestuvės')->assertHeader('X-Robots-Tag', 'noindex');
        $this->get($this->sub('jonas', $this->album->slug.'/'.$photo->id))->assertOk();
        $this->get($this->sub('jonas', $this->album->slug.'/zip'))->assertOk();
    }

    public function test_a_locked_gallery_on_a_subdomain_remembers_the_photo_the_guest_asked_for(): void
    {
        $photo = $this->ready('a.jpg');
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $photoUrl = $this->sub('jonas', $this->album->slug.'/'.$photo->id);

        $this->get($photoUrl)->assertRedirect($this->sub('jonas', $this->album->slug));

        $this->assertSame($photoUrl, session('url.intended'));
    }

    public function test_a_reserved_label_is_refused_on_the_shared_routes_too(): void
    {
        $this->post($this->sub('www', '_locale'), ['locale' => 'en'])->assertNotFound();
        $this->post($this->sub('jonas', '_locale'), ['locale' => 'en', 'return' => '/'.$this->album->slug])->assertRedirect();
    }

    public function test_the_old_path_keeps_working_with_subdomains_present(): void
    {
        $photo = $this->ready('a.jpg');

        $this->get($this->photoUrlOf($photo))->assertOk();
        $this->get(route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]))->assertOk();
    }

    public function test_another_photographers_subdomain_does_not_show_the_gallery(): void
    {
        $other = new Account(['plan' => $this->account->plan]);
        $other->slug = 'ona';
        $other->email = 'ona@example.com';
        $other->save();

        $this->get($this->sub('ona', $this->album->slug))->assertNotFound();
        $this->get($this->sub('ona-foto', $this->album->slug))->assertNotFound();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedLabels(): array
    {
        return [
            'www' => ['www'],
            'admin' => ['admin'],
            'mail' => ['mail'],
            'a path of the app' => ['salygos'],
            'a pattern' => ['ftdskfoto'],
            'too short' => ['ab'],
            'a double hyphen' => ['a--b'],
            'two labels' => ['a.b'],
        ];
    }

    #[DataProvider('refusedLabels')]
    public function test_a_subdomain_the_slug_policy_refuses_is_a_404_even_with_a_gallery_behind_it(string $label): void
    {
        // Tikras fotografas su tokiu adresu: atmeta Subdomains::eligible, o ne tai, kad paskyros nėra.
        $this->account->forceFill(['slug' => $label])->save();

        $this->get($this->sub($label, $this->album->slug))->assertNotFound();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function appPaths(): array
    {
        return [
            'the landing page' => [''],
            'the cabinet' => ['app'],
            'the cabinet albums' => ['app/albums/new'],
            'login' => ['login'],
            'a login link' => ['login/abc'],
            'registration' => ['registracija'],
            'terms' => ['salygos'],
            'the report form' => ['pranesti'],
            'an invite' => ['invite/abc'],
            'admin' => ['admin/login'],
        ];
    }

    #[DataProvider('appPaths')]
    public function test_only_the_gallery_is_served_on_a_subdomain(string $path): void
    {
        $this->get($this->sub('jonas', $path))->assertNotFound();
    }

    public function test_the_same_paths_work_on_the_main_domain(): void
    {
        $this->get('http://localhost/login')->assertOk();
        $this->get('http://localhost/salygos')->assertOk();
        $this->get('http://localhost/registracija')->assertOk();
    }

    public function test_the_language_switcher_works_on_the_subdomain(): void
    {
        $this->post($this->sub('jonas', '_locale'), ['locale' => 'en', 'return' => '/'.$this->album->slug])
            ->assertRedirect()
            ->assertCookie(GuestLocale::cookieName(), 'en');
    }

    public function test_links_inside_the_gallery_follow_the_address_the_guest_came_by(): void
    {
        $photo = $this->ready('a.jpg');
        $slug = $this->album->slug;
        // Adresas – prieš pirmą užklausą: po jos route() imtų subdomeno serverį.
        $oldPath = $this->photoUrlOf($photo);
        $oldBack = route('gallery.show', ['photographer' => 'jonas', 'gallery' => $slug]).'#'.$photo->id;

        $this->get($this->sub('jonas', $slug.'/'.$photo->id))
            ->assertOk()
            ->assertSee('http://jonas.localhost/'.$slug.'#'.$photo->id, false)
            ->assertDontSee('http://jonas.localhost/jonas/'.$slug, false);

        $this->get($oldPath)->assertOk()->assertSee($oldBack, false);
    }

    public function test_gallery_links_keep_the_path_form_outside_a_subdomain_and_refuse_other_routes(): void
    {
        $this->assertSame(
            route('gallery.show', ['photographer' => 'jonas', 'gallery' => 'x-k7m2qx']),
            GalleryLinks::route('gallery.show', ['photographer' => 'jonas', 'gallery' => 'x-k7m2qx']),
        );

        $this->expectException(InvalidArgumentException::class);
        GalleryLinks::route('home');
    }

    public function test_cookies_carry_the_host_prefix_and_are_host_only_and_secure(): void
    {
        foreach ([config('session.cookie'), DeviceCookie::name(), GuestLocale::cookieName()] as $name) {
            $this->assertStringStartsWith('__Host-', $name);
        }

        $this->assertNull(config('session.domain'));
        $this->assertSame('/', config('session.path'));
        $this->assertTrue((bool) config('session.secure'));

        $device = DeviceCookie::make('token');
        $this->assertTrue($device->isSecure());
        $this->assertNull($device->getDomain());
        $this->assertSame('/', $device->getPath());

        $guest = GuestLocale::makeCookie('en');
        $this->assertTrue($guest->isSecure());
        $this->assertNull($guest->getDomain());

        $session = $this->get($this->sub('jonas', $this->album->slug))->getCookie(config('session.cookie'), false);
        $this->assertNotNull($session);
        $this->assertTrue($session->isSecure());
        $this->assertNull($session->getDomain());
        $this->assertSame('/', $session->getPath());
    }

    public function test_a_host_cookie_with_a_domain_or_without_secure_is_refused_at_boot(): void
    {
        foreach (['session.domain' => '.ftd.sk', 'session.secure' => false, 'session.path' => '/app'] as $key => $value) {
            config([$key => $value]);

            try {
                (new AppServiceProvider($this->app))->boot();
                $this->fail('The provider accepted '.$key.'='.var_export($value, true));
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('__Host-', $e->getMessage());
            }

            config([$key => $key === 'session.domain' ? null : ($key === 'session.secure' ? true : '/')]);
        }
    }
}
