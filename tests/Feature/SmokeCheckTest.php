<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Dūmų patikra eina per tikrą HTTPS ir saugyklas, todėl visa ji paleidžiama tik serveryje (PR aprašas). Čia – kad
 * nepavykęs žingsnis duoda klaidos kodą ir pakvietimo žetonas į išvestį nepatenka.
 */
class SmokeCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failing_site_fails_without_printing_the_invite_token(): void
    {
        Http::fake(['*' => Http::response('down', 502)]);

        $this->assertSame(1, Artisan::call('ftdsk:smoke', ['--url' => 'https://ftd.example']));

        $this->assertStringContainsString('FAIL GET /invite/… → 502', Artisan::output());
        $this->assertStringNotContainsString($this->inviteToken(), Artisan::output());
    }

    public function test_an_unreachable_site_fails_without_printing_the_invite_token(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->assertSame(1, Artisan::call('ftdsk:smoke', ['--url' => 'https://ftd.example']));

        $this->assertStringContainsString('FAIL cannot connect to ftd.example', Artisan::output());
        $this->assertStringNotContainsString($this->inviteToken(), Artisan::output());
    }

    private function inviteToken(): string
    {
        $url = '';
        Http::assertSent(function (Request $request) use (&$url): bool {
            $url = $request->url();

            return str_starts_with($url, 'https://ftd.example/invite/');
        });

        $token = substr($url, strlen('https://ftd.example/invite/'));
        $this->assertGreaterThan(20, strlen($token));

        return $token;
    }
}
