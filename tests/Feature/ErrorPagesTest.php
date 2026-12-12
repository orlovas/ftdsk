<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use App\Http\Middleware\SetLocale;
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
        // Testuose CSRF netikrinamas, todėl išimtis metama ten, kur ją mestų tikrinimas: prieš maršruto middleware.
        Route::middleware('web')->post('/_test/expired', fn () => throw new TokenMismatchException);
        Route::middleware(['web', SetLocale::class])->group(function () {
            Route::post('/_test/expired-guest', fn () => throw new TokenMismatchException);
            Route::get('/_test/broken-guest', fn () => throw new RuntimeException('slapta detalė'));
        });
        Route::get('/_test/broken', fn () => throw new RuntimeException('slapta detalė'));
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
        config(['database.default' => 'not-there', 'session.driver' => 'database']);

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

    public function test_the_cabinet_does_not_follow_the_guest_cookie(): void
    {
        $this->withCredentials()->withCookie(GuestLocale::cookieName(), 'en')
            ->post('/_test/expired')
            ->assertStatus(419)
            ->assertSee('<html lang="lt">', false);
    }
}
