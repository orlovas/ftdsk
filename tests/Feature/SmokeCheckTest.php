<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Dūmų patikra eina per tikrą HTTPS ir saugyklas, todėl visa ji paleidžiama tik serveryje (PR aprašas). Čia – kad
 * nepavykęs žingsnis duoda klaidos kodą ir pakvietimo žetonas į išvestį nepatenka.
 */
class SmokeCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unreachable_site_fails_without_printing_the_invite_token(): void
    {
        Http::fake(['*' => Http::response('down', 502)]);

        $this->artisan('ftdsk:smoke', ['--url' => 'https://ftd.example'])
            ->expectsOutput('FAIL GET /invite/… → 502')
            ->assertFailed();

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://ftd.example/invite/'));
    }
}
