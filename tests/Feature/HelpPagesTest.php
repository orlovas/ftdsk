<?php

namespace Tests\Feature;

use App\Support\HelpArticle;
use App\Support\HelpLibrary;
use App\Support\Locales;
use App\Support\Subdomains;
use Tests\TestCase;

/** Pagalbos puslapiai: atsidaro be slapukų ir formų, veda vienas į kitą, o nežinomas adresas – 404. */
class HelpPagesTest extends TestCase
{
    private const HOST = 'help.localhost';

    private const ENV = ['FTDSK_HELP_HOST' => self::HOST, 'FTDSK_HELP_ENABLED' => 'true'];

    protected function setUp(): void
    {
        // Maršrutai registruojami paleidžiant programą (kaip HelpHostTest).
        foreach (self::ENV as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv($name.'='.$value);
        }

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach (array_keys(self::ENV) as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);
        }
    }

    private function help(string $path): string
    {
        return 'http://'.self::HOST.'/'.ltrim($path, '/');
    }

    public function test_every_article_and_its_topic_open_without_cookies_and_forms(): void
    {
        $library = new HelpLibrary;
        $opened = 0;

        foreach (Locales::all() as $locale) {
            foreach (array_keys($library->topics()) as $topic) {
                $topicPath = $locale.'/'.$library->topicSlug($topic, $locale);

                foreach ($library->articles($topic, $locale) as $slug => $article) {
                    $pair = $library->pair($article, $topic, Locales::other($locale));
                    $this->assertInstanceOf(HelpArticle::class, $pair);

                    foreach ([$topicPath, $topicPath.'/'.$slug] as $path) {
                        $response = $this->get($this->help($path))->assertOk()
                            ->assertSee('<html lang="'.$locale.'">', false)
                            ->assertSee($article->title)
                            ->assertDontSee('<form', false)
                            ->assertDontSee('noindex', false)
                            ->assertDontSee(':web_px', false);
                        $this->assertSame([], $response->headers->getCookies(), $path);
                        $this->assertStringContainsString("script-src 'self'", (string) $response->headers->get('Content-Security-Policy'));
                        $this->assertNull($response->headers->get('X-Robots-Tag'));
                    }

                    // Kalbos perjungiklis veda į tą patį straipsnį, kelias atgal – į temą.
                    $other = Locales::other($locale);
                    $this->get($this->help($topicPath.'/'.$slug))
                        ->assertSee('href="/'.$other.'/'.$library->topicSlug($topic, $other).'/'.$pair->slug.'"', false)
                        ->assertSee('href="/'.$topicPath.'"', false)
                        ->assertSee('aria-current="page"', false);
                    $opened++;
                }
            }
        }

        $this->assertGreaterThan(0, $opened);
    }

    public function test_home_shows_all_topics_and_links_only_those_with_articles(): void
    {
        $library = new HelpLibrary;

        foreach (Locales::all() as $locale) {
            $response = $this->get($this->help($locale))->assertOk()->assertDontSee('<form', false);

            foreach (array_keys($library->topics()) as $topic) {
                $link = 'href="/'.$locale.'/'.$library->topicSlug($topic, $locale).'"';
                $response->assertSee(__('help.topics.'.$topic, [], $locale));
                $library->articles($topic, $locale) === []
                    ? $response->assertDontSee($link, false)
                    : $response->assertSee($link, false);
            }
        }

        // Prisijungimas ir teisiniai puslapiai – pagrindiniame domene.
        $this->get($this->help(Locales::default()))
            ->assertSee('href="'.Subdomains::address(Subdomains::mainHost(), '/login').'"', false)
            ->assertSee('href="'.Subdomains::address(Subdomains::mainHost(), '/privatumas').'"', false);
    }

    public function test_unknown_addresses_and_path_traversal_are_not_found(): void
    {
        foreach ([
            'lt/nera', 'lt/pradzia', 'lt/for-guests', 'en/sveciams',
            'lt/sveciams/nera', 'lt/sveciams/download-all-photos', 'lt/sveciams/atsisiusti-visas-nuotraukas.md',
            'lt/sveciams/..', 'lt/../sveciams', 'lt/sveciams/..%2F..%2Ftopics', 'lt/%2E%2E/README',
            'lt/sveciams/atsisiusti-visas-nuotraukas/daugiau',
        ] as $path) {
            $this->get($this->help($path))->assertNotFound();
        }
    }

    public function test_articles_are_not_served_from_the_main_domain(): void
    {
        $this->get('http://localhost/lt/sveciams/atsisiusti-visas-nuotraukas')->assertNotFound();
    }
}
