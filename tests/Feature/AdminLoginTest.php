<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Http\Middleware\AuthenticateAdmin;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Tests\Feature\Admin\ChecksAdminActionRoutes;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use ChecksAdminActionRoutes;
    use RefreshDatabase;

    private const EMAIL = 'owner@example.lt';

    private const PASSWORD = 'correct horse battery';

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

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
                ->post('/admin/login', ['email' => $email, 'password' => $password, 'code' => $this->code()])
                ->assertRedirect('/admin/login')
                ->assertSessionHasErrors(['email' => __('admin.login.failed')]);

            $this->assertGuest('admin');
        }
    }

    public function test_a_wrong_or_missing_code_is_refused_like_a_wrong_password(): void
    {
        $admin = $this->createAdmin();

        foreach (['000000', '', 'abcdef', $this->code(2)] as $i => $code) {
            $this->login(self::PASSWORD, "10.0.3.$i", $code)->assertSessionHasErrors(['email' => __('admin.login.failed')]);
            $this->assertGuest('admin');
        }

        $this->assertNull($admin->refresh()->totp_last_step);
    }

    public function test_a_wrong_password_does_not_use_up_the_code(): void
    {
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
        $this->createAdmin();
        $code = $this->code();

        $this->login('wrong password!', '10.0.4.1', $code)->assertSessionHasErrors('email');
        $this->login(self::PASSWORD, '10.0.4.2', $code)->assertRedirect('/admin');
    }

    public function test_a_code_works_once_and_the_next_step_works_again(): void
    {
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
        $this->createAdmin();
        $code = $this->code();

        $this->login(self::PASSWORD, '10.0.5.1', $code)->assertRedirect('/admin');
        $this->post('/admin/logout');
        $this->app['auth']->forgetGuards();

        $this->login(self::PASSWORD, '10.0.5.2', $code)->assertSessionHasErrors(['email' => __('admin.login.failed')]);
        $this->assertGuest('admin');

        $this->travel(30)->seconds();
        $this->login(self::PASSWORD, '10.0.5.3')->assertRedirect('/admin');
    }

    public function test_the_previous_step_is_accepted_for_a_slow_phone_clock_and_spaces_are_ignored(): void
    {
        // Laikas užšaldytas žingsnio viduryje: kodas ir serveris skaičiuoja tą patį žingsnį.
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
        $this->createAdmin();
        $code = $this->code(1);

        $this->login(self::PASSWORD, '10.0.6.1', substr($code, 0, 3).' '.substr($code, 3))->assertRedirect('/admin');
    }

    public function test_a_disabled_admin_does_not_use_up_the_code(): void
    {
        $admin = $this->createAdmin();
        $admin->disabled_at = now();
        $admin->save();
        $this->travelTo(now()->startOfMinute()->addSeconds(15));

        $this->login()->assertSessionHasErrors(['email' => __('admin.login.failed')]);

        $this->assertNull($admin->refresh()->totp_last_step);
    }

    public function test_after_a_code_is_accepted_an_older_step_from_the_drift_window_is_refused(): void
    {
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
        $this->createAdmin();

        $this->login(self::PASSWORD, '10.0.7.1', $this->code())->assertRedirect('/admin');
        $this->post('/admin/logout');
        $this->app['auth']->forgetGuards();

        $this->login(self::PASSWORD, '10.0.7.2', $this->code(1))->assertSessionHasErrors(['email' => __('admin.login.failed')]);
        $this->assertGuest('admin');
    }

    public function test_a_code_sent_as_a_list_is_refused_with_the_same_error(): void
    {
        $this->createAdmin();

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => self::EMAIL, 'password' => self::PASSWORD, 'code' => ['123456']])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['email' => __('admin.login.failed')]);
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

    public function test_ipv6_addresses_of_one_48_network_share_the_per_address_limit(): void
    {
        config(['ftdsk.login.ipv6_prefix' => 48, 'ftdsk.rate_limits.guest_ipv6_prefix' => 64]);
        $this->createAdmin();

        // Kiekvienas bandymas iš kito /56 (taigi ir kito /64), bet to paties /48: riba skaičiuojama pagal login.ipv6_prefix.
        for ($i = 1; $i <= 5; $i++) {
            $this->login('wrong password!', "2001:db8:1:{$i}00::1");
        }

        $this->login(self::PASSWORD, '2001:db8:1:ff00::1')->assertSessionHasErrors(['email' => __('admin.login.failed')]);
        $this->assertGuest('admin');

        $this->login(self::PASSWORD, '2001:db8:2::1')->assertRedirect('/admin');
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

    public function test_admin_routes_that_write_are_login_logout_or_admin_actions(): void
    {
        // Taisyklė, ne sąrašas (Sergej, 2026-12-07, W3): rašyti gali prisijungimas, atsijungimas ir maršrutai, kurie
        // praeina veiksmų patikrą (AuthenticateAdmin anksčiau, vienas AuthorizeAdminAction, vienas maršrutas veiksmui).
        $writing = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'admin.') && array_diff($route->methods(), ['GET', 'HEAD']) !== []) {
                $writing[] = $name;
            }
        }

        $this->assertContains('admin.login.store', $writing);
        $this->assertContains('admin.logout', $writing);
        $this->assertSame([], $this->adminActionRouteViolations(Route::getRoutes()->getRoutes()));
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

    private function login(string $password = self::PASSWORD, string $ip = '10.9.9.9', ?string $code = null): TestResponse
    {
        return $this->from('/admin/login')
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/admin/login', ['email' => self::EMAIL, 'password' => $password, 'code' => $code ?? $this->code()]);
    }

    /**
     * Kodas, kurį dabar (arba prieš $stepsAgo žingsnių) rodytų programėlė.
     */
    private function code(int $stepsAgo = 0): string
    {
        return TOTP::createFromSecret(self::SECRET, new NativeClock)->at(now()->getTimestamp() - 30 * $stepsAgo);
    }

    private function createAdmin(string $email = self::EMAIL): Admin
    {
        $admin = new Admin;
        $admin->email = $email;
        $admin->password_hash = Hash::make(self::PASSWORD);
        $admin->totp_secret = self::SECRET;
        $admin->role = AdminRole::Owner;
        $admin->save();

        return $admin;
    }
}
