<?php

namespace Tests\Feature\Admin;

use App\Services\AdminTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * B1 karkasas: pradinis ekranas su navigacija, el. paštu ir atsijungimu; nuoroda yra tada ir tik tada, kai yra ekrano maršrutas.
 */
class AdminHomeTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    /**
     * Visi ekranai iš docs/admin/BRIEF.md ir W1: maršruto vardas => navigacijos teksto raktas.
     */
    private const SCREENS = [
        'admin.accounts' => 'admin.nav.accounts',
        'admin.invites' => 'admin.nav.invites',
        'admin.albums' => 'admin.nav.albums',
        'admin.photos' => 'admin.nav.photos',
        'admin.jobs' => 'admin.nav.jobs',
        'admin.zip-parts' => 'admin.nav.zip',
        'admin.log' => 'admin.nav.log',
    ];

    public function test_without_login_home_sends_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_home_shows_the_layout_with_navigation_email_and_stub(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin()->assertRedirect('/admin');

        $this->get('/admin')
            ->assertOk()
            ->assertSee(__('admin.home.title'))
            ->assertSee(__('admin.home.stub'))
            ->assertSee(__('admin.nav.home'))
            ->assertSee(self::ADMIN_EMAIL)
            ->assertSee(__('admin.logout'))
            ->assertSee('action="'.route('admin.logout').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_navigation_links_exactly_the_screens_whose_route_exists(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $response = $this->get('/admin')->assertOk();

        // Sąrašas – visi brifo ekranai; naujas ekranas šio testo nekeičia: jo nuoroda atsiranda kartu su maršrutu.
        foreach (self::SCREENS as $name => $label) {
            $link = '>'.e((string) __($label)).'</a>';

            if (Route::has($name)) {
                $response->assertSee('href="'.route($name).'"', false)->assertSee($link, false);
            } else {
                $response->assertDontSee($link, false);
            }
        }
    }

    public function test_a_navigation_link_appears_when_the_screen_route_appears(): void
    {
        $missing = array_values(array_filter(array_keys(self::SCREENS), fn (string $name): bool => ! Route::has($name)));

        if ($missing === []) {
            // Visi ekranai jau yra: nuorodas tikrina testas aukščiau.
            $this->addToAssertionCount(1);

            return;
        }

        $this->createAdmin();
        $this->loginAsAdmin();
        $name = $missing[0];

        $this->get('/admin')->assertOk()->assertDontSee('>'.e((string) __(self::SCREENS[$name])).'</a>', false);

        Route::get('/admin/'.str_replace('admin.', '', $name), fn () => '')->name($name);
        Route::getRoutes()->refreshNameLookups();

        $this->get('/admin')
            ->assertOk()
            ->assertSee('href="'.route($name).'"', false)
            ->assertSee('>'.e((string) __(self::SCREENS[$name])).'</a>', false);
    }

    public function test_home_never_shows_secret_column_values(): void
    {
        $secret = (new AdminTotp)->newSecret();
        $admin = $this->createAdmin(totpSecret: $secret);
        $this->loginAsAdmin();

        $response = $this->get('/admin')->assertOk();

        $response->assertDontSee($admin->password_hash);
        $response->assertDontSee($secret);
        $response->assertDontSee((string) $admin->getRawOriginal('totp_secret'));
    }
}
