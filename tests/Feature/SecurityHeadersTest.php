<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * S2: naršyklės saugos antraštės visuose programos atsakymuose (Content-Security-Policy, Permissions-Policy, COOP).
 */
class SecurityHeadersTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const REPORT_ONLY = 'Content-Security-Policy-Report-Only';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.security.csp_enforce' => false,
            'ftdsk.previews.bunny.public_url' => null,
            'ftdsk.originals.public_endpoint' => null,
            'ftdsk.originals.endpoint' => null,
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_the_landing_the_gallery_the_cabinet_and_the_admin_all_carry_the_headers(): void
    {
        $this->ready('a.jpg');

        $pages = [
            'landing' => $this->get('/'),
            'landing en' => $this->get('/en'),
            'gallery' => $this->get($this->urlOf($this->album)),
            'cabinet' => $this->asDevice($this->ownerDevice)->get(route('app.albums')),
            'upload' => $this->asDevice($this->ownerDevice)->get(route('app.albums.create')),
            'admin login' => $this->get('/admin/login'),
            'not found' => $this->get('/nera-tokio-adreso'),
        ];

        foreach ($pages as $name => $response) {
            $this->assertHeaders($response, $name);
        }

        foreach (['landing', 'landing en', 'gallery', 'cabinet', 'upload', 'admin login'] as $name) {
            $pages[$name]->assertOk();
        }

        $pages['not found']->assertNotFound();
    }

    public function test_the_policy_is_report_only_until_enforcement_is_switched_on(): void
    {
        $response = $this->get('/');

        $this->assertNotNull($response->headers->get(self::REPORT_ONLY));
        $this->assertNull($response->headers->get('Content-Security-Policy'));

        config(['ftdsk.security.csp_enforce' => true]);

        $response = $this->get('/');

        $this->assertNotNull($response->headers->get('Content-Security-Policy'));
        $this->assertNull($response->headers->get(self::REPORT_ONLY));
        $this->assertSame($this->policyOf($response), $response->headers->get('Content-Security-Policy'));
    }

    public function test_the_base_policy_has_no_hosts_when_none_are_configured(): void
    {
        $this->assertSame(
            "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; "
            ."connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self' https://checkout.stripe.com; base-uri 'self'; object-src 'none'",
            $this->policyOf($this->get('/')),
        );
    }

    public function test_hosts_come_from_the_config_into_img_src_and_connect_src_only(): void
    {
        config([
            'ftdsk.previews.bunny.public_url' => 'https://ftdsk.b-cdn.net/previews/',
            'ftdsk.originals.public_endpoint' => 'https://s3.waw.io.cloud.ovh.net',
            'ftdsk.originals.endpoint' => 'http://s3:9000',
        ]);

        $directives = $this->directivesOf($this->get('/'));

        $this->assertSame("'self' data: https://ftdsk.b-cdn.net", $directives['img-src']);
        $this->assertSame("'self' https://s3.waw.io.cloud.ovh.net https://ftdsk.b-cdn.net", $directives['connect-src']);

        // form-action – vienintelė vieta su fiksuotu svetimu adresu: Stripe Checkout (D-484); jis nuo konfigūracijos nepriklauso.
        $this->assertSame("'self' https://checkout.stripe.com", $directives['form-action']);

        foreach (array_diff_key($directives, ['img-src' => 1, 'connect-src' => 1, 'form-action' => 1]) as $directive => $sources) {
            $this->assertStringNotContainsString('http', $sources, $directive);
        }
    }

    public function test_the_app_endpoint_is_used_for_uploads_when_there_is_no_public_one_and_a_port_is_kept(): void
    {
        config(['ftdsk.originals.endpoint' => 'http://localhost:9000/ignored/path']);

        $this->assertSame("'self' http://localhost:9000", $this->directivesOf($this->get('/'))['connect-src']);
    }

    public function test_an_address_that_is_not_http_is_left_out(): void
    {
        config(['ftdsk.previews.bunny.public_url' => 'javascript:alert(1)', 'ftdsk.originals.public_endpoint' => 'not a url']);

        $directives = $this->directivesOf($this->get('/'));

        $this->assertSame("'self' data:", $directives['img-src']);
        $this->assertSame("'self'", $directives['connect-src']);
    }

    private function assertHeaders(TestResponse $response, string $page): void
    {
        $policy = $this->policyOf($response);

        $this->assertStringContainsString("object-src 'none'", $policy, $page);
        $this->assertStringContainsString("form-action 'self' https://checkout.stripe.com;", $policy, $page);
        $this->assertSame('camera=(), microphone=(), geolocation=(), payment=()', $response->headers->get('Permissions-Policy'), $page);
        $this->assertSame('same-origin', $response->headers->get('Cross-Origin-Opener-Policy'), $page);
        // Šias antraštes jau deda Caddy: programa jų dubliuoti neturi.
        foreach (['Strict-Transport-Security', 'X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy'] as $header) {
            $this->assertNull($response->headers->get($header), $page.': '.$header);
        }
    }

    private function policyOf(TestResponse $response): string
    {
        return (string) ($response->headers->get('Content-Security-Policy') ?? $response->headers->get(self::REPORT_ONLY));
    }

    /**
     * @return array<string, string>
     */
    private function directivesOf(TestResponse $response): array
    {
        $directives = [];

        foreach (explode('; ', $this->policyOf($response)) as $part) {
            [$name, $sources] = explode(' ', $part, 2);
            $directives[$name] = $sources;
        }

        return $directives;
    }
}
