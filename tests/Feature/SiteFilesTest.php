<?php

namespace Tests\Feature;

use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** robots.txt pagal serverį ir sitemap.xml su tikru indeksuojamų puslapių sąrašu. */
class SiteFilesTest extends TestCase
{
    use RefreshDatabase;

    /** Nuorodų peržiūrų robotai: be jų bendrinama galerijos nuoroda liktų be kortelės. */
    private const PREVIEW_BOTS = ['facebookexternalhit', 'WhatsApp', 'TelegramBot', 'Twitterbot'];

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function modes(): array
    {
        return [
            'one domain' => [[], 'http://localhost', 'http://jonas.localhost'],
            'two domains' => [['app.url' => 'https://ftdsk.com', 'ftdsk.subdomains.root' => 'ftd.sk'], 'https://ftdsk.com', 'https://jonas.ftd.sk'],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('modes')]
    public function test_the_main_domain_allows_everyone_and_names_the_sitemap(array $settings, string $main, string $sub): void
    {
        config($settings + ['ftdsk.landing.enabled' => true]);

        $response = $this->get($main.'/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

        $this->assertSame("User-agent: *\nDisallow:\n\nSitemap: {$main}/sitemap.xml\n", $response->getContent());
        $this->assertEmpty($response->headers->getCookies());
        $this->assertStringNotContainsString('Sitemap', (string) $this->get($sub.'/robots.txt')->getContent());

        config(['ftdsk.landing.enabled' => false]);
        $this->assertSame("User-agent: *\nDisallow:\n", $this->get($main.'/robots.txt')->assertOk()->getContent());
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('modes')]
    public function test_a_gallery_subdomain_refuses_ai_robots_only(array $settings, string $main, string $sub): void
    {
        config($settings);

        $robots = (string) $this->get($sub.'/robots.txt')->assertOk()->getContent();
        $rules = $this->rules($robots);

        foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider', 'meta-externalagent', 'meta-externalfetcher', 'meta-webindexer'] as $bot) {
            $this->assertSame('/', $rules[strtolower($bot)] ?? null, $bot);
        }

        $this->assertSame('', $rules['*']);

        foreach ([...self::PREVIEW_BOTS, 'Googlebot', 'Bingbot'] as $bot) {
            $this->assertArrayNotHasKey(strtolower($bot), $rules, $bot);
        }

        $this->assertStringNotContainsString('Sitemap', $robots);
    }

    public function test_a_reserved_subdomain_gets_nothing(): void
    {
        $this->get('http://admin.localhost/robots.txt')->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('modes')]
    public function test_the_sitemap_is_on_the_main_domain_only_and_only_with_the_landing_on(array $settings, string $main, string $sub): void
    {
        config($settings + ['ftdsk.landing.enabled' => true]);

        $this->get($main.'/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->get($sub.'/sitemap.xml')->assertNotFound();

        config(['ftdsk.landing.enabled' => false]);
        $this->get($main.'/sitemap.xml')->assertNotFound();
    }

    public function test_the_sitemap_lists_exactly_the_indexable_pages_with_their_languages(): void
    {
        config(['ftdsk.landing.enabled' => true]);

        $xml = simplexml_load_string((string) $this->get('/sitemap.xml')->getContent());
        $this->assertNotFalse($xml);

        // Kalbų rinkinys kiekvienam adresui – tas pats, kurį rodo paties puslapio <link rel="alternate">.
        $listed = [];
        foreach ($xml->url as $url) {
            $listed[] = (string) $url->loc;

            $alternates = [];
            foreach ($url->children('http://www.w3.org/1999/xhtml')->link as $link) {
                $alternates[(string) $link->attributes()?->hreflang] = (string) $link->attributes()?->href;
            }
            $this->assertSame([...Locales::all(), 'x-default'], array_keys($alternates));

            preg_match_all('/rel="alternate" hreflang="([^"]+)" href="([^"]+)"/', (string) $this->get((string) $url->loc)->getContent(), $onPage);
            $this->assertSame(array_combine($onPage[1], $onPage[2]), $alternates, (string) $url->loc);
        }

        $indexable = [];
        foreach ($this->parameterlessPaths() as $path) {
            $response = $this->get('/'.ltrim($path, '/'));
            $html = (string) $response->getContent();

            if ($response->status() === 200
                && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
                && ! str_contains($html, 'noindex')
                && ! str_contains((string) $response->headers->get('X-Robots-Tag'), 'noindex')) {
                $indexable[] = url($path);
            }
        }

        sort($listed);
        sort($indexable);
        $this->assertNotEmpty($indexable);
        $this->assertSame($indexable, $listed);
    }

    /**
     * GET maršrutai be parametrų ir be domeno; „up“ – serverio sveikatos patikra, ne puslapis.
     *
     * @return list<string>
     */
    private function parameterlessPaths(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $route): bool => in_array('GET', $route->methods(), true)
                && $route->getDomain() === null
                && ! str_contains($route->uri(), '{')
                && $route->uri() !== 'up')
            ->map(fn (LaravelRoute $route): string => $route->uri())
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, string> robotas (mažosiomis) => jo „Disallow“
     */
    private function rules(string $robots): array
    {
        $rules = [];
        $agents = [];

        foreach (explode("\n", $robots) as $line) {
            if (preg_match('/\AUser-agent:\s*(\S+)\z/', $line, $match) === 1) {
                $agents[] = strtolower($match[1]);
            } elseif (preg_match('/\ADisallow:\s*(.*)\z/', $line, $match) === 1) {
                foreach ($agents as $agent) {
                    $rules[$agent] = $match[1];
                }
                $agents = [];
            }
        }

        return $rules;
    }
}
