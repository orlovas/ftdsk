<?php

namespace Tests\Feature\Landing;

use App\Zip\ZipReconciler;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Pradinio puslapio iliustracijos lyginamos su tikrais puslapiais, kuriuos atvaizduoja programa: pasikeitus galerijai,
 * testas krenta, kol pradinis puslapis neatnaujintas.
 */
class LandingPreviewTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ftdsk.landing.enabled' => true, 'ftdsk.landing.demo_url' => null]);
    }

    /** @return array<string, array{string, string}> */
    public static function locales(): array
    {
        return ['lt' => ['/', 'lt'], 'en' => ['/en', 'en']];
    }

    #[DataProvider('locales')]
    public function test_the_sample_gallery_and_the_phone_have_the_buttons_of_the_real_gallery(string $path, string $locale): void
    {
        $landing = $this->page($this->get($path));
        $real = $this->buttons($this->page($this->realGallery($locale)), 'gallery__main');
        $this->assertCount(3, $real);

        foreach (['landing-gallery-bar', 'landing-phone'] as $block) {
            $this->assertSame($real, $this->buttons($landing, $block), $block);
        }
    }

    #[DataProvider('locales')]
    public function test_the_gallery_and_the_single_photo_count_the_same_photos(string $path, string $locale): void
    {
        $page = $this->page($this->get($path));

        $facts = $this->one($page, "//*[contains(concat(' ', @class, ' '), ' landing-gallery-bar ')]//*[contains(@class, 'gallery__facts')]")->textContent;
        $this->assertSame(1, preg_match('/· (\d+) /u', $facts, $total));
        $this->assertStringContainsString('/ '.$total[1], $this->one($page, "//*[contains(@class, 'landing-dark__meta')]")->textContent);
    }

    #[DataProvider('locales')]
    public function test_the_illustrations_have_no_controls(string $path, string $locale): void
    {
        $page = $this->page($this->get($path));

        foreach (['landing-gallery-bar', 'landing-phone'] as $block) {
            $this->assertCount(0, $page->query("//*[contains(concat(' ', @class, ' '), ' {$block} ')]//*[self::a or self::button or self::input or self::select or self::textarea or @tabindex or @id]") ?: [], $block);
        }
    }

    public function test_the_free_until_note_ends_with_one_full_stop(): void
    {
        config(['ftdsk.landing.free_until' => '2028-03-31']);

        $this->get('/')->assertOk()->assertSeeText('2028 m. kovo 31 d.')->assertDontSeeText('d..');
        $this->get('/en')->assertOk()->assertSeeText('31 March 2028.')->assertDontSeeText('2028..');
    }

    /** Paskelbta galerija su nuotraukomis dviejuose skyriuose ir paruoštu ZIP: yra visi jos mygtukai. */
    private function realGallery(string $locale): TestResponse
    {
        $this->setUpGallery();

        try {
            $this->processed($this->accepted('Ceremonija/a.jpg', 'a'), 1500, 1000);
            $this->processed($this->accepted('Vakarėlis/b.jpg', 'b'), 1500, 1000);
            $this->travel((int) config('ftdsk.publication.quiet_minutes') + 1)->minutes();
            app(ZipReconciler::class)->reconcile($this->album->refresh());
            $this->asNewBrowser();

            return $this->withHeader('Accept-Language', $locale)->get($this->urlOf($this->album));
        } finally {
            $this->tearDownGallery();
        }
    }

    /** @return list<array{string, string}> mygtukų užrašai ir klasės ta tvarka, kuria jie yra puslapyje */
    private function buttons(DOMXPath $page, string $block): array
    {
        $buttons = [];
        foreach ($page->query("//*[contains(concat(' ', @class, ' '), ' {$block} ')]//*[@class='gallery__buttons']/*") ?: [] as $node) {
            $this->assertInstanceOf(DOMElement::class, $node);
            $buttons[] = [trim($node->textContent), $node->getAttribute('class')];
        }

        return $buttons;
    }

    private function page(TestResponse $response): DOMXPath
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$response->assertOk()->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    private function one(DOMXPath $page, string $query): DOMElement
    {
        $nodes = $page->query($query);
        $this->assertNotFalse($nodes);
        $this->assertCount(1, $nodes, $query);
        $node = $nodes->item(0);
        $this->assertInstanceOf(DOMElement::class, $node);

        return $node;
    }
}
