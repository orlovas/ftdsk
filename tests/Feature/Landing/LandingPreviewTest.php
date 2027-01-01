<?php

namespace Tests\Feature\Landing;

use App\Enums\GuestEmailAsk;
use App\Support\CoverFrame;
use App\Zip\ZipReconciler;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Pradinio puslapio iliustracijos lyginamos su tikrais puslapiais, kuriuos atvaizduoja programa: pasikeitus galerijai
 * arba albumo ekranui, testas krenta, kol pradinis puslapis neatnaujintas.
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
    public function test_the_album_screen_shows_only_what_the_real_screen_says(string $path, string $locale): void
    {
        $landing = $this->page($this->get($path));
        $album = $this->one($landing, "//*[contains(concat(' ', @class, ' '), ' landing-album ')]");
        $this->assertSame('img', $album->getAttribute('role'));
        $this->assertSame(__('landing.album.label', [], $locale), $album->getAttribute('aria-label'));

        // Skaičiai, datos ir failų vardai – pavyzdžio duomenys; visa kita turi būti ir tikrame ekrane.
        $shown = array_filter($this->texts($landing, "//*[contains(concat(' ', @class, ' '), ' landing-album ')]//text()"), fn (string $text): bool => preg_match('/^([\d\s·:-]*|RM_\d+\.jpg)$/u', $text) !== 1);
        $this->assertGreaterThan(30, count($shown));
        $this->assertSame([], array_values(array_diff($shown, $this->texts($this->page($this->realAlbumScreen($locale)), '//main//text()'))));
    }

    #[DataProvider('locales')]
    public function test_the_album_head_has_the_actions_of_the_real_screen(string $path, string $locale): void
    {
        $actions = function (DOMXPath $page): array {
            $found = [];
            foreach ($page->query("//*[@class='album__actions']/*[not(self::input)]") ?: [] as $node) {
                $this->assertInstanceOf(DOMElement::class, $node);
                $found[] = [trim((string) preg_replace('/\s+/u', ' ', $node->textContent)), $node->getAttribute('class'), $node->getElementsByTagName('svg')->length];
            }

            return $found;
        };

        $real = $actions($this->page($this->realAlbumScreen($locale)));
        $this->assertCount(3, $real);
        $this->assertSame($real, $actions($this->page($this->get($path))));
    }

    #[DataProvider('locales')]
    public function test_the_covers_look_like_the_cover_of_the_real_gallery(string $path, string $locale): void
    {
        $lines = fn (DOMXPath $page, string $block): array => array_map(
            fn (DOMElement $line): string => $line->getAttribute('class'),
            iterator_to_array($page->query("//*[contains(concat(' ', @class, ' '), ' {$block} ')]//*[@class='cover__text']//p") ?: [], false),
        );
        $real = $lines($this->page($this->realGallery($locale)), 'cover');
        $this->assertSame(['cover__title display-font', 'cover__facts'], $real);

        $landing = $this->page($this->get($path));
        foreach (['landing-cover', 'landing-phone__cover'] as $block) {
            $this->assertSame($real, $lines($landing, $block), $block);

            // Telefone stačiai: gulsčia nuotrauka telpa visa, stačia užpildo ekraną – kaip tikroje galerijoje.
            $cover = $this->one($landing, "//*[contains(concat(' ', @class, ' '), ' {$block} ')]");
            $image = $cover->getElementsByTagName('img')->item(0);
            $this->assertInstanceOf(DOMElement::class, $image);
            $view = CoverFrame::defaultPhoneMode((int) $image->getAttribute('width'), (int) $image->getAttribute('height'));
            $this->assertStringContainsString('cover--'.$view, $cover->getAttribute('class'));

            // Didysis viršelis telefone atrodo kaip tikras tik su tikros galerijos klasėmis.
            if ($block === 'landing-cover') {
                $this->assertContains('cover', explode(' ', $cover->getAttribute('class')));
                $this->assertContains('cover__image', explode(' ', $image->getAttribute('class')));
            }

            // Ant viršelio – tik pavadinimas, data ir nuotraukų skaičius: nei fotografo vardo, nei vietos, nei mygtukų.
            $texts = $this->texts($landing, "//*[contains(concat(' ', @class, ' '), ' {$block} ')]//text()");
            $this->assertCount(2, $texts, $block);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} · \d+ \p{L}+$/u', $texts[1]);
        }
        $this->assertSame(__('landing.sample.album', [], $locale), $this->one($landing, "//*[contains(concat(' ', @class, ' '), ' landing-cover ')]//p[1]")->textContent);
    }

    #[DataProvider('locales')]
    public function test_the_sections_add_up_to_the_whole_album(string $path, string $locale): void
    {
        $page = $this->page($this->get($path));

        [$all, $ceremony, $party] = array_map(intval(...), $this->texts($page, "//*[contains(concat(' ', @class, ' '), ' landing-album ')]//*[@class='album__section']/span[2]//text()"));
        $this->assertGreaterThan(0, $ceremony);
        $this->assertSame($all, $ceremony + $party);
        $this->assertStringContainsString('/ '.$all, $this->one($page, "//*[contains(@class, 'landing-dark__meta')]")->textContent);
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

    /** Tikras albumo ekranas su tais pačiais pavadinimais, skyriais ir svečiais kaip pradiniame puslapyje. */
    private function realAlbumScreen(string $locale): TestResponse
    {
        $this->setUpGallery();

        try {
            $this->account->forceFill(['locale' => $locale])->save();
            $this->album->forceFill(['published_at' => now()])->save();
            foreach (['ceremony', 'party'] as $section) {
                $this->processed($this->accepted(__('landing.album.'.$section, [], $locale).'/a.jpg', $section), 1500, 1000);
            }
            $this->album->forceFill(['title' => __('landing.sample.album', [], $locale), 'guest_email_ask' => GuestEmailAsk::Action, 'download_pin_encrypted' => '0427'])->save();
            $this->album->guests()->create(['email' => 'mama@example.com']);
            $this->album->guests()->create(['email' => 'ruta@example.com'])->forceFill(['submitted_at' => CarbonImmutable::parse('2026-06-20 19:05', (string) config('ftdsk.display_timezone'))->utc()])->save();

            return $this->asDevice($this->ownerDevice)->get(route('app.albums.photos', ['album' => $this->album->id]));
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

    /** @return list<string> netušti tekstai, tarpai suvienodinti */
    private function texts(DOMXPath $page, string $query): array
    {
        $texts = [];
        foreach ($page->query($query) ?: [] as $node) {
            $texts[] = trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
        }

        return array_values(array_filter($texts, fn (string $text): bool => $text !== ''));
    }
}
