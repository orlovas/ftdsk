<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * 419 ir 500 puslapiai naudoja mūsų maketą (Laravel numatytieji turi inline stilius, kuriuos CSP blokuoja).
 */
class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        // Testuose CSRF netikrinamas, todėl išimtį meta pats maršrutas; kad tikrinimas eina po SetLocale – atskiras testas.
        Route::middleware('web')->post('/_test/expired', fn () => throw new TokenMismatchException);
        Route::middleware(['web', SetLocale::class])->group(function () {
            Route::post('/_test/expired-guest', fn () => throw new TokenMismatchException);
            Route::get('/_test/broken-guest', fn () => throw new RuntimeException('slapta detalė'));
        });
        // Su sesija: nepasiekiama bazė krenta jau StartSession, kaip serveryje.
        Route::middleware('web')->get('/_test/broken', fn () => throw new RuntimeException('slapta detalė'));
    }

    public function test_an_expired_form_gets_our_page(): void
    {
        $response = $this->post('/_test/expired')
            ->assertStatus(419)
            ->assertSee('css/ftdsk.css')
            ->assertSeeText(__('ftdsk.errors.expired.title'))
            ->assertSeeText(__('ftdsk.errors.expired.text'));

        $this->assertStringNotContainsString('<style', $response->getContent());
    }

    public function test_a_server_error_needs_neither_the_database_nor_the_session(): void
    {
        $previous = [config('database.default'), config('session.driver')];
        config([
            'database.connections.unreachable' => ['driver' => 'sqlite', 'database' => '/no-such-directory/ftdsk.sqlite'],
            'database.default' => 'unreachable',
            'session.driver' => 'database',
        ]);

        try {
            $response = $this->get('/_test/broken');
        } finally {
            config(['database.default' => $previous[0], 'session.driver' => $previous[1]]);
        }

        $response->assertStatus(500)
            ->assertSee('css/ftdsk.css')
            ->assertSeeText(__('ftdsk.errors.server_error.title'))
            ->assertDontSee('slapta detalė');

        $this->assertStringNotContainsString('<style', $response->getContent());
    }

    public function test_guests_get_both_pages_in_their_language(): void
    {
        $en = fn () => $this->withCredentials()->withCookie(GuestLocale::cookieName(), 'en');

        $en()->post('/_test/expired-guest')
            ->assertStatus(419)
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.expired.title', [], 'en'));

        $en()->get('/_test/broken-guest')
            ->assertStatus(500)
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.server_error.title', [], 'en'));
    }

    public function test_the_gallery_language_is_set_before_the_csrf_check(): void
    {
        $this->app->make(Kernel::class);
        $order = app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName('gallery.unlock'));
        $position = fn (string $class): int => (int) array_key_first(array_filter($order, fn ($name) => is_string($name) && is_a($name, $class, true)));

        $this->assertGreaterThan(0, $position(SetLocale::class));
        $this->assertLessThan($position(PreventRequestForgery::class), $position(SetLocale::class));
    }

    public function test_the_cabinet_does_not_follow_the_guest_cookie(): void
    {
        $this->withCredentials()->withCookie(GuestLocale::cookieName(), 'en')
            ->post('/_test/expired')
            ->assertStatus(419)
            ->assertSee('<html lang="lt">', false);
    }
}
