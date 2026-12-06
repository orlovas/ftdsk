<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Užklausų ribos adresams, kurie aktyvuoja įrenginį arba išduoda pasirašytas nuorodas (B-02, PR 7). Prisijungimo laiško
 * (LoginMailTest), administratoriaus prisijungimo (AdminLoginLogTest) ir galerijos slaptažodžio (GalleryAccessTest) ribos
 * tikrinamos savo testuose: jos skaičiuojamos valdikliuose.
 */
class RateLimitsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function limitedRoutes(): array
    {
        return [
            'invite activation' => ['invite.activate', 'throttle:10,1'],
            'login link activation' => ['login.activate', 'throttle:10,1'],
            'original download' => ['gallery.photo.download', 'throttle:signed-links'],
            'zip part download' => ['gallery.zip.download', 'throttle:signed-links'],
            'upload links' => ['app.albums.uploads.open', 'throttle:upload-links'],
        ];
    }

    #[DataProvider('limitedRoutes')]
    public function test_the_route_has_its_limit(string $name, string $middleware): void
    {
        $this->assertContains($middleware, Route::getRoutes()->getByName($name)?->gatherMiddleware() ?? []);
    }

    public function test_activation_links_answer_429_after_ten_tries_a_minute_from_one_address(): void
    {
        // Abu adresai turi bendrą throttle:10,1 skaitiklį vienam IP (taip pat ir /app/account/email), todėl adresai skirtingi.
        foreach (['10.1.1.1' => '/invite/'.str_repeat('a', 43), '10.1.2.1' => '/login/'.str_repeat('a', 43)] as $ip => $url) {
            for ($i = 0; $i < 10; $i++) {
                $this->assertNotSame(429, $this->withServerVariables(['REMOTE_ADDR' => $ip])->post($url)->getStatusCode());
            }

            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post($url)->assertStatus(429);
            $this->assertNotSame(429, $this->withServerVariables(['REMOTE_ADDR' => $ip.'0'])->post($url)->getStatusCode());
        }
    }

    public function test_signed_link_downloads_are_limited_per_address_and_the_refusal_is_in_lithuanian(): void
    {
        config(['ftdsk.rate_limits.signed_links_per_minute' => 3]);
        $download = '/jonas/vestuves-bcdf/'.str_repeat('0', 26).'/download';
        $zipPart = '/jonas/vestuves-bcdf/zip/'.str_repeat('1', 26);

        // Riba bendra abiem adresams: originalai ir ZIP dalys skaičiuojami kartu.
        $this->withServerVariables(['REMOTE_ADDR' => '10.2.2.2'])->get($download)->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '10.2.2.2'])->get($zipPart)->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '10.2.2.2'])->get($download)->assertNotFound();

        $this->withServerVariables(['REMOTE_ADDR' => '10.2.2.2'])->get($zipPart)
            ->assertStatus(429)
            ->assertSeeText(__('ftdsk.errors.too_many_requests.title'));
        $this->withServerVariables(['REMOTE_ADDR' => '10.2.2.3'])->get($download)->assertNotFound();
    }

    public function test_ipv6_addresses_of_one_network_share_the_limit(): void
    {
        config(['ftdsk.rate_limits.signed_links_per_minute' => 1]);
        $download = '/jonas/vestuves-bcdf/'.str_repeat('0', 26).'/download';

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:1::1'])->get($download)->assertNotFound();
        // Tas pats /48 (ftdsk.login.ipv6_prefix): kitas adresas tos pačios linijos ribos neapeina.
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::9'])->get($download)->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:2:1::1'])->get($download)->assertNotFound();
    }
}
