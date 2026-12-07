<?php

namespace Tests\Feature\Admin;

use App\Admin\Navigation;
use App\Services\AdminTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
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
     * Sąmoningai nepriklauso nuo App\Admin\Navigation: taip pagaunama rašybos klaida maršruto varde ar pamirštas ekranas.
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

    public function test_home_shows_the_layout_with_navigation_and_email(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin()->assertRedirect('/admin');

        $this->get('/admin')
            ->assertOk()
            ->assertSee(__('admin.home.title'))
            ->assertSee(__('admin.nav.home'))
            ->assertSee(self::ADMIN_EMAIL)
            ->assertSee(__('admin.logout'))
            ->assertSee('action="'.route('admin.logout').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    /**
     * E1: suvestinė pakeitė B1 žymeklį.
     */
    public function test_home_shows_the_attention_summary(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin')
            ->assertOk()
            ->assertSee(__('admin.home.attention'))
            ->assertSee(__('admin.home.queues'));
    }

    public function test_navigation_links_exactly_the_screens_whose_route_exists(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin')->assertOk()->getContent();

        // Naujas ekranas šio testo nekeičia: jo nuoroda atsiranda kartu su maršrutu.
        foreach (self::SCREENS as $name => $label) {
            if (Route::has($name)) {
                $this->assertMatchesRegularExpression($this->linkPattern(route($name), (string) __($label)), $html, "no link to $name");
            } else {
                $this->assertStringNotContainsString('>'.e((string) __($label)).'</a>', $html, "a link to $name without a route");
                $this->assertStringNotContainsString('/admin/'.str_replace('admin.', '', $name), $html, "an address of $name without a route");
            }
        }
    }

    public function test_navigation_skips_a_screen_without_a_route_and_shows_it_once_the_route_exists(): void
    {
        // Atskiras maršrutų rinkinys: tikrinimas nepriklauso nuo to, kurie ekranai jau padaryti.
        Route::setRoutes(new RouteCollection);
        Route::get('/admin', fn () => '')->name('admin.home');
        Route::get('/admin/albums', fn () => '')->name('admin.albums');
        Route::getRoutes()->refreshNameLookups();

        $this->assertSame(
            [__('admin.nav.home'), __('admin.nav.albums')],
            array_column(Navigation::links(), 'label'),
        );

        Route::get('/admin/jobs', fn () => '')->name('admin.jobs');
        Route::getRoutes()->refreshNameLookups();

        $links = Navigation::links();
        $this->assertSame([__('admin.nav.home'), __('admin.nav.albums'), __('admin.nav.jobs')], array_column($links, 'label'));
        $this->assertSame(route('admin.jobs'), $links[2]['url']);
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

    /**
     * Viena nuoroda: tas adresas ir tas tekstas tame pačiame <a>.
     */
    private function linkPattern(string $url, string $label): string
    {
        return '#<a [^>]*href="'.preg_quote(e($url), '#').'"[^>]*>'.preg_quote(e($label), '#').'</a>#';
    }
}
