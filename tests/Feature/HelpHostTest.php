<?php

namespace Tests\Feature;

use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pagalbos serveris (FTDSK_HELP_HOST): jame veikia tik pagalbos maršrutai ir /up. Maršrutų sąrašas neperrašytas ranka:
 * einama per visus programos maršrutus, todėl naujas maršrutas be atskiro leidimo šiame serveryje turi likti uždarytas.
 * Vietoje šaknis – localhost, todėl help.localhost tiktų ir fotografo subdomenui: pagalbos serveris tikrinamas pirmas.
 */
class HelpHostTest extends TestCase
{
    protected const HOST = 'help.localhost';

    private const ENV = ['FTDSK_HELP_HOST' => self::HOST, 'FTDSK_HELP_ENABLED' => 'true'];

    protected function setUp(): void
    {
        // Maršrutai registruojami paleidžiant programą, todėl aplinka nustatoma prieš parent::setUp().
        foreach ($this->environment() as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv($name.'='.$value);
        }

        parent::setUp();
    }

    /** @return array<string, string> */
    protected function environment(): array
    {
        return self::ENV;
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach (array_keys($this->environment()) as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);
        }
    }

    private function help(string $path = ''): string
    {
        return 'http://'.self::HOST.'/'.ltrim($path, '/');
    }

    /** Adresas, kurį šis maršrutas priima: parametrams parenkama reikšmė, atitinkanti jo „where“ šabloną. */
    private function sample(RouteDefinition $route): string
    {
        return (string) preg_replace_callback('/\{(\w+)\??\}/', function (array $match) use ($route): string {
            $pattern = $route->wheres[$match[1]] ?? null;

            foreach (['x', 'p/x', str_repeat('0', 26), str_repeat('0', 64), '1'] as $candidate) {
                if ($pattern === null || preg_match('#\A(?:'.$pattern.')\z#', $candidate) === 1) {
                    return $candidate;
                }
            }

            $this->fail('No sample value for {'.$match[1].'} of '.$route->uri());
        }, $route->uri());
    }

    /**
     * Visi programos maršrutai, išskyrus pagalbos ir /up, kiekvienas su savo metodais.
     *
     * @return array<string, array{string, string}> „METODAS adresas“ => [metodas, adresas]
     */
    private function otherRoutes(): array
    {
        $requests = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if ($route->getDomain() === self::HOST || $route->uri() === 'up') {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $url = $this->help($this->sample($route));
                $requests[$method.' '.$url] = [$method, $url];
            }
        }

        return $requests;
    }

    private function assertNoCookiesAndNoForm(TestResponse $response): void
    {
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringNotContainsString('<form', (string) $response->getContent());
    }

    public function test_every_other_route_is_closed_on_the_help_host(): void
    {
        $requests = $this->otherRoutes();

        // Kad patikra nebūtų tuščia: šie įėjimai tikrai yra tarp tikrinamų.
        foreach (['login', 'app/export', 'admin/login', 'registracija', 'api/v1/me', 'x/x'] as $path) {
            $this->assertArrayHasKey('GET '.$this->help($path), $requests);
        }

        foreach ($requests as $name => [$method, $url]) {
            // Pradinio puslapio „/“ ir „/en“ bei /up adresus pagalbos serveryje užima jos pačios maršrutai.
            if ($method === 'GET' && in_array($url, [$this->help(), $this->help('en'), $this->help('up')], true)) {
                continue;
            }

            $response = $this->call($method, $url);

            $this->assertSame(404, $response->getStatusCode(), $name);
            $this->assertSame([], $response->headers->getCookies(), $name);
        }
    }

    public function test_no_method_opens_anything_else_on_the_help_host(): void
    {
        $paths = array_unique(array_map(fn (array $request): string => $request[1], array_values($this->otherRoutes())));

        $own = [$this->help(), $this->help('lt'), $this->help('en'), $this->help('up')];

        foreach (array_unique([...$paths, ...$own]) as $url) {
            // GET ir HEAD atsako tik pagalbos adresai, kiti metodai – niekur.
            $reading = in_array($url, $own, true) ? [] : ['GET', 'HEAD'];

            foreach ([...$reading, 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
                $response = $this->call($method, $url, server: [
                    'HTTP_ORIGIN' => 'http://localhost',
                    'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
                ]);

                $this->assertSame(404, $response->getStatusCode(), $method.' '.$url);
                $this->assertSame([], $response->headers->getCookies(), $method.' '.$url);
                $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'), $method.' '.$url);
            }
        }
    }

    public function test_a_trailing_dot_in_the_host_opens_nothing(): void
    {
        foreach (['', 'lt', 'login', 'app', 'up/x'] as $path) {
            $this->assertNoCookiesAndNoForm($this->get('http://'.self::HOST.'./'.$path)->assertNotFound());
        }
    }

    public function test_a_scheme_or_port_in_the_configured_host_does_not_open_the_app(): void
    {
        foreach (['https://'.self::HOST, self::HOST.':8000', 'HTTP://'.self::HOST.'./'] as $value) {
            config(['ftdsk.help.host' => $value]);

            $this->get($this->help('login'))->assertNotFound();
            $this->get($this->help())->assertHeader('Location', 'http://'.self::HOST.':8000/lt');
        }
    }

    public function test_the_root_redirects_by_the_browser_language(): void
    {
        foreach (['' => 'lt', 'lt-LT,lt;q=0.9' => 'lt', 'en-GB,en;q=0.9' => 'en', 'ru' => 'lt'] as $header => $locale) {
            $response = $this->withHeader('Accept-Language', $header)->get($this->help())
                ->assertStatus(302)
                ->assertHeader('Location', 'http://'.self::HOST.':8000/'.$locale)
                ->assertHeader('Vary', 'Accept-Language');

            $this->assertNoCookiesAndNoForm($response);
        }
    }

    public function test_each_language_has_its_own_page_without_cookies_or_forms(): void
    {
        foreach (['lt' => 'Pagalba', 'en' => 'Help'] as $locale => $title) {
            $response = $this->get($this->help($locale))
                ->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee($title);

            $this->assertNoCookiesAndNoForm($response);
        }
    }

    public function test_unknown_paths_are_not_found(): void
    {
        foreach (['nothing', 'lt/nothing', 'pagalba', 'help'] as $path) {
            $this->assertNoCookiesAndNoForm($this->get($this->help($path))->assertNotFound());
        }
    }

    public function test_with_the_switch_off_only_the_health_check_answers(): void
    {
        config(['ftdsk.help.enabled' => false]);

        foreach (['', 'lt', 'en', 'login'] as $path) {
            $this->get($this->help($path))->assertNotFound();
        }

        $this->assertNoCookiesAndNoForm($this->get($this->help('up'))->assertOk());
        $this->get('http://localhost/pagalba')->assertNotFound();
        $this->get('http://localhost/help')->assertNotFound();
    }

    public function test_the_main_domain_links_to_the_help_host_from_configuration_only(): void
    {
        $target = 'http://'.self::HOST.':8000/';

        foreach (['pagalba', 'help'] as $path) {
            $this->get('http://localhost/'.$path)->assertStatus(302)->assertHeader('Location', $target);
            $this->get('http://evil.example/'.$path)->assertStatus(302)->assertHeader('Location', $target);
            $this->withHeader('X-Forwarded-Host', 'evil.example')->get('http://localhost/'.$path)
                ->assertStatus(302)->assertHeader('Location', $target);
        }

        $this->withHeader('X-Forwarded-Host', 'evil.example')->get($this->help())
            ->assertHeader('Location', $target.'lt');
    }

    public function test_a_help_host_equal_to_the_main_domain_is_ignored(): void
    {
        config(['ftdsk.help.host' => 'localhost']);

        $this->get('http://localhost/login')->assertOk();
        $this->get('http://localhost/pagalba')->assertNotFound();
    }
}
