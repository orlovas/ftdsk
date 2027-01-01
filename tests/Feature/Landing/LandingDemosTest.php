<?php

namespace Tests\Feature\Landing;

use DOMDocument;
use DOMXPath;
use Tests\TestCase;

/** Pradinio puslapio blokas „Pavyzdinės galerijos“: tik užduoti adresai; vien vestuvių nepakanka – į jas veda mygtukai. */
class LandingDemosTest extends TestCase
{
    private const LINKS = "//section[@id='galerijos']//a[contains(@class,'landing-demos__link')]";

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.demo_url' => 'https://pavyzdys.ftd.sk/vestuves',
            'ftdsk.landing.demo_urls' => [
                'family' => 'https://pavyzdys.ftd.sk/seima',
                'event' => 'https://pavyzdys.ftd.sk/renginys',
                'product' => 'https://pavyzdys.ftd.sk/produktai',
            ],
        ]);
    }

    public function test_four_demos_in_both_languages_marked_as_samples(): void
    {
        foreach ([
            'home' => ['Pavyzdinės galerijos', 'Pavyzdinė galerija', ['Vestuvės', 'Šeimos fotosesija', 'Verslo renginys', 'Produktų fotografija']],
            'home.en' => ['Sample galleries', 'Sample gallery', ['Wedding', 'Family session', 'Business event', 'Product photography']],
        ] as $route => [$title, $label, $names]) {
            $page = $this->page($route);

            $this->assertSame($title, trim($page->query("//section[@id='galerijos']//h2")->item(0)->textContent));

            $links = $page->query(self::LINKS);
            $this->assertCount(4, $links);

            foreach (['vestuves', 'seima', 'renginys', 'produktai'] as $i => $slug) {
                $link = $links->item($i);
                $this->assertSame('https://pavyzdys.ftd.sk/'.$slug, $link->getAttribute('href'));
                $this->assertStringContainsString($names[$i], $link->textContent);
                $this->assertStringContainsString($label, $link->textContent);
            }
        }
    }

    public function test_missing_url_hides_only_that_demo(): void
    {
        config(['ftdsk.landing.demo_urls.family' => null, 'ftdsk.landing.demo_urls.product' => '']);

        $links = $this->page('home')->query(self::LINKS);

        $this->assertCount(2, $links);
        $this->assertSame('https://pavyzdys.ftd.sk/renginys', $links->item(1)->getAttribute('href'));
    }

    public function test_block_is_absent_without_demos_beside_the_wedding_one(): void
    {
        config(['ftdsk.landing.demo_urls' => ['family' => null, 'event' => null, 'product' => null]]);
        $this->assertCount(0, $this->page('home')->query("//section[@id='galerijos']"));

        config(['ftdsk.landing.demo_url' => null]);
        $this->assertCount(0, $this->page('home')->query("//section[@id='galerijos']"));
    }

    private function page(string $route): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML($this->get(route($route))->assertOk()->getContent(), LIBXML_NOERROR);

        return new DOMXPath($document);
    }
}
