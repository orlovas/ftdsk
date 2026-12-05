<?php

namespace Tests\Feature\Admin;

use App\Services\AdminTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * B1 karkasas: pradinis ekranas su navigacija, el. paštu ir atsijungimu; nesukurtų ekranų nuorodų nėra.
 */
class AdminHomeTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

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

    public function test_navigation_has_no_links_to_screens_that_do_not_exist_yet(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $response = $this->get('/admin')->assertOk();

        // „albums“ išimta C2: ekranas jau yra, jo nuoroda teisėta (Sergej sutikimas PR C2).
        foreach (['accounts', 'invites', 'photos', 'jobs', 'zip-parts'] as $screen) {
            $response->assertDontSee('/admin/'.$screen, false);
        }
    }

    public function test_a_navigation_link_appears_when_the_screen_route_exists(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        Route::get('/admin/albums', fn () => '')->name('admin.albums');
        Route::getRoutes()->refreshNameLookups();

        $this->get('/admin')
            ->assertOk()
            ->assertSee(__('admin.nav.albums'))
            ->assertSee('href="'.route('admin.albums').'"', false);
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
