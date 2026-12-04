<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Http\Middleware\AuthenticateAdmin;
use App\Models\Admin;
use App\Services\AdminTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.lt';

    private const PASSWORD = 'correct horse battery';

    public function test_without_login_the_admin_area_sends_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee(__('admin.login.title'));
    }

    public function test_the_right_password_opens_the_admin_area_without_caching_or_indexing(): void
    {
        $admin = $this->createAdmin();

        $this->login()->assertRedirect('/admin');

        $response = $this->get('/admin')
            ->assertOk()
            ->assertSee(self::EMAIL)
            ->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->assertNotNull($admin->refresh()->last_login_at);
    }

    public function test_every_refusal_looks_the_same(): void
    {
        $this->createAdmin();
        $disabled = $this->createAdmin('gone@example.lt');
        $disabled->disabled_at = now();
        $disabled->save();

        foreach ([
            [self::EMAIL, 'wrong password!'],
            ['nobody@example.lt', self::PASSWORD],
            ['gone@example.lt', self::PASSWORD],
        ] as $i => [$email, $password]) {
            $this->from('/admin/login')
                ->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
                ->post('/admin/login', ['email' => $email, 'password' => $password])
                ->assertRedirect('/admin/login')
                ->assertSessionHasErrors(['email' => __('admin.login.failed')]);

            $this->assertGuest('admin');
        }
    }

    public function test_more_than_five_attempts_a_minute_from_one_address_are_refused_even_with_the_right_password(): void
    {
        $this->createAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->login('wrong password!');
        }

        $this->login()->assertSessionHasErrors(['email' => __('admin.login.failed')]);
        $this->assertGuest('admin');

        $this->travel(61)->seconds();

        $this->login()->assertRedirect('/admin');
    }

    public function test_ten_failures_lock_the_email_for_fifteen_minutes_after_the_last_one_from_any_address(): void
    {
        $this->createAdmin();

        // Nesėkmės išsibarsčiusios per 9 minutes: užraktas skaičiuojamas nuo paskutinės, ne nuo pirmos.
        for ($i = 0; $i < 10; $i++) {
            $this->login('wrong password!', "10.0.1.$i");
            $this->travel(1)->minutes();
        }

        $this->travel(13)->minutes();
        $this->login(self::PASSWORD, '10.0.2.1')->assertSessionHasErrors(['email' => __('admin.login.failed')]);
        $this->assertGuest('admin');

        $this->travel(2)->minutes();
        $this->login(self::PASSWORD, '10.0.2.2')->assertRedirect('/admin');
    }

    public function test_login_gives_a_new_session_id_and_no_remember_cookie(): void
    {
        $this->createAdmin();
        $this->get('/admin/login');
        $before = $this->app['session']->getId();

        $response = $this->login()->assertRedirect('/admin');

        $this->assertNotSame($before, $this->app['session']->getId());
        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertStringStartsNotWith('remember_', $cookie->getName());
        }
    }

    public function test_every_admin_route_except_the_login_form_requires_an_admin(): void
    {
        $open = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'admin.') && ! in_array(AuthenticateAdmin::class, $route->gatherMiddleware(), true)) {
                $open[] = $name;
            }
        }

        sort($open);
        $this->assertSame(['admin.login', 'admin.login.store'], $open);
    }

    public function test_disabling_the_admin_ends_an_open_session(): void
    {
        $admin = $this->createAdmin();
        $this->login();

        $admin->disabled_at = now();
        $admin->save();
        $this->app['auth']->forgetGuards();

        $this->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
    }

    public function test_the_session_ends_after_thirty_idle_minutes(): void
    {
        $this->createAdmin();
        $this->login();

        $this->travel(29)->minutes();
        $this->get('/admin')->assertOk();

        $this->travel(31)->minutes();
        $this->app['auth']->forgetGuards();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_the_session_ends_eight_hours_after_login_even_when_active(): void
    {
        $this->createAdmin();
        $this->login();

        for ($i = 0; $i < 23; $i++) {
            $this->travel(20)->minutes();
            $this->get('/admin')->assertOk();
        }

        $this->travel(20)->minutes();
        $this->app['auth']->forgetGuards();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_logout_ends_the_session(): void
    {
        $this->createAdmin();
        $this->login();

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        // Guard kešuoja „atsijungta“ tarp užklausų; patikriname, kad ir pati sesija nebeturi administratoriaus.
        $this->app['auth']->forgetGuards();

        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_the_only_admin_routes_that_write_are_login_and_logout(): void
    {
        $writing = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'admin.') && array_diff($route->methods(), ['GET', 'HEAD']) !== []) {
                $writing[] = $name;
            }
        }

        sort($writing);
        $this->assertSame(['admin.login.store', 'admin.logout'], $writing);
    }

    public function test_without_admin_enabled_there_are_no_admin_routes(): void
    {
        config(['ftdsk.admin.enabled' => false]);
        $this->app['router']->setRoutes(new RouteCollection);
        Route::middleware('web')->group(base_path('routes/web.php'));
        Route::getRoutes()->refreshNameLookups();

        $this->assertNull(Route::getRoutes()->getByName('admin.login'));
        $this->get('/admin/login')->assertNotFound();
    }

    private function login(string $password = self::PASSWORD, string $ip = '10.9.9.9'): TestResponse
    {
        return $this->from('/admin/login')
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/admin/login', ['email' => self::EMAIL, 'password' => $password]);
    }

    private function createAdmin(string $email = self::EMAIL): Admin
    {
        $admin = new Admin;
        $admin->email = $email;
        $admin->password_hash = Hash::make(self::PASSWORD);
        $admin->totp_secret = (new AdminTotp)->newSecret();
        $admin->role = AdminRole::Owner;
        $admin->save();

        return $admin;
    }
}
