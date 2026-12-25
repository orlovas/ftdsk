<?php

namespace Tests\Feature\Landing;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pradinio puslapio iliustracijos rodo tikrą galeriją ir tikrą albumo ekraną: užrašai imami iš tų pačių vertimų,
 * todėl pakeitus juos produkte pasikeičia ir čia.
 */
class LandingPreviewTest extends TestCase
{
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
        $this->changeTexts($locale, ['gallery.zip.download' => 'Siustis-X', 'gallery.slideshow.start' => 'Ziureti-X', 'gallery.share.start' => 'Dalintis-X']);
        $page = $this->page($this->get($path));

        foreach (['landing-gallery-bar', 'landing-phone'] as $block) {
            $this->assertSame(
                ['Siustis-X', 'Ziureti-X', 'Dalintis-X'],
                $this->texts($page, "//*[contains(concat(' ', @class, ' '), ' {$block} ')]//*[contains(concat(' ', @class, ' '), ' button ')]"),
                $block,
            );
        }
    }

    #[DataProvider('locales')]
    public function test_the_album_screen_follows_the_sample_gallery_and_the_texts_of_the_real_screen(string $path, string $locale): void
    {
        $this->changeTexts($locale, ['albums.screen.settings' => 'Nustatymai-X', 'share.copy_link' => 'Kopija-X']);
        $page = $this->page($this->get($path));
        $album = $this->one($page, "//*[contains(concat(' ', @class, ' '), ' landing-album ')]");

        $this->assertSame('img', $album->getAttribute('role'));
        $this->assertSame(__('landing.album.label', [], $locale), $album->getAttribute('aria-label'));

        $text = $album->textContent;
        foreach (['Nustatymai-X', 'Kopija-X', __('landing.sample.album', [], $locale), __('ftdsk.access.mode.open', [], $locale), __('guests.submitted', ['when' => ''], $locale)] as $expected) {
            $this->assertStringContainsString(trim($expected), $text);
        }

        // Skyrių suma lygi visų nuotraukų skaičiui, o jis – tas pats kaip pavyzdinėje galerijoje.
        [$all, $ceremony, $party] = array_map(intval(...), $this->texts($page, "//*[contains(concat(' ', @class, ' '), ' landing-album ')]//*[@class='album__section']/span[2]"));
        $this->assertGreaterThan(0, $ceremony);
        $this->assertSame($all, $ceremony + $party);
        $facts = $this->one($page, "//*[contains(concat(' ', @class, ' '), ' landing-gallery-bar ')]//*[contains(@class, 'gallery__facts')]")->textContent;
        $this->assertStringContainsString(' '.$all.' ', $facts);
        $this->assertStringContainsString('/ '.$all, $this->one($page, "//*[contains(@class, 'landing-dark__meta')]")->textContent);
    }

    #[DataProvider('locales')]
    public function test_the_album_screen_is_a_picture_without_controls(string $path, string $locale): void
    {
        $page = $this->page($this->get($path));

        foreach (['landing-album', 'landing-gallery-bar', 'landing-phone'] as $block) {
            $this->assertCount(0, $page->query("//*[contains(concat(' ', @class, ' '), ' {$block} ')]//*[self::a or self::button or self::input or self::select or self::textarea or @tabindex or @id]") ?: [], $block);
        }
    }

    public function test_the_free_until_note_ends_with_one_full_stop(): void
    {
        config(['ftdsk.landing.free_until' => '2028-03-31']);

        $this->get('/')->assertOk()->assertSeeText('2028 m. kovo 31 d.')->assertDontSeeText('d..');
        $this->get('/en')->assertOk()->assertSeeText('31 March 2028.')->assertDontSeeText('2028..');
    }

    /** @param array<string, string> $lines */
    private function changeTexts(string $locale, array $lines): void
    {
        // Pirma įkeliama visa grupė: kitaip ją įkeliant pakeitimai būtų perrašyti.
        __('ftdsk.brand', [], $locale);
        app('translator')->addLines(array_combine(array_map(fn (string $key): string => 'ftdsk.'.$key, array_keys($lines)), $lines), $locale);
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

    /** @return list<string> */
    private function texts(DOMXPath $page, string $query): array
    {
        $texts = [];
        foreach ($page->query($query) ?: [] as $node) {
            $texts[] = trim($node->textContent);
        }

        return $texts;
    }
}
