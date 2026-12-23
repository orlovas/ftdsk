<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Support\Subdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Svečio galerijos antraštė: pavadinimas, viena eilutė „data · kiekis“ ir mygtukai „Atsisiųsti“, „Peržiūrėti“, „Bendrinti“.
 * Kaip veikia „Bendrinti“, tikrina naršyklė: tests/browser/gallery-share.mjs.
 */
class GalleryHeadTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->ready('a.jpg');
        $this->ready('b.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_the_download_stands_first_and_the_other_two_buttons_wait_for_the_scripts(): void
    {
        $head = $this->headHtml();

        $this->assertSame([
            ['button gallery__download', 'Atsisiųsti', false],
            ['button button--outline', 'Peržiūrėti', true],
            ['button button--outline', 'Bendrinti', true],
        ], $this->buttons($head));
        $this->assertStringContainsString('js/gallery-share.js', (string) $this->get($this->urlOf($this->album))->getContent());
    }

    public function test_a_temporary_password_leaves_only_the_two_outlined_buttons(): void
    {
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas'])->assertRedirect();

        $this->assertSame([
            ['button button--outline', 'Peržiūrėti', true],
            ['button button--outline', 'Bendrinti', true],
        ], $this->buttons($this->headHtml()));
    }

    public function test_the_line_under_the_title_has_the_date_and_the_count_or_only_the_count(): void
    {
        $this->assertSame('2 nuotraukos', $this->facts());

        $this->album->forceFill(['shot_on' => '2026-12-12'])->save();
        $this->assertSame('2026-12-12 · 2 nuotraukos', $this->facts());

        $this->withHeader('Accept-Language', 'en');
        $this->assertSame('2026-12-12 · 2 photos', $this->facts());
    }

    public function test_the_shared_address_has_no_parameters_and_keeps_the_host_of_the_guest(): void
    {
        $path = $this->urlOf($this->album);
        $this->assertStringContainsString('data-url="'.$path.'"', $this->headHtml($path.'?utm_source=laiskas&a=1'));

        $subdomain = Subdomains::url('jonas', $this->album->slug);
        $this->assertStringContainsString('data-url="'.$subdomain.'"', $this->headHtml($subdomain.'?utm_source=laiskas'));
    }

    public function test_the_share_button_has_texts_in_both_languages_and_the_title_as_text(): void
    {
        $this->album->forceFill(['title' => 'Ona & "Jonas"'])->save();
        $this->assertStringContainsString('data-title="Ona &amp; &quot;Jonas&quot;" data-copied="Nuoroda nukopijuota" hidden>Bendrinti</button>', $this->headHtml());

        $this->withHeader('Accept-Language', 'en');
        $this->assertStringContainsString('data-copied="'.__('ftdsk.gallery.zip.copied', [], 'en').'" hidden>Share</button>', $this->headHtml());
    }

    public function test_an_empty_gallery_has_no_buttons(): void
    {
        $this->get($this->urlOf($this->publishedAlbum('Tuščia')))
            ->assertOk()
            ->assertDontSee('gallery__head', false)
            ->assertDontSee('gallery-share', false);
    }

    private function headHtml(?string $url = null): string
    {
        $html = (string) $this->get($url ?? $this->urlOf($this->album))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, preg_match('#<div class="gallery__head">.*?<p class="gallery__shared[^>]*></p>#s', $html, $found));

        return $found[0];
    }

    private function facts(): string
    {
        preg_match('#<p class="gallery__facts muted">(.*?)</p>#s', $this->headHtml(), $found);

        return trim((string) preg_replace('/\s+/', ' ', strip_tags($found[1])));
    }

    /**
     * Klasė, užrašas ir ar mygtukas paslėptas, kol neveikia scenarijus.
     *
     * @return list<array{string, string, bool}>
     */
    private function buttons(string $head): array
    {
        preg_match_all('#<(?:a|button) class="(button[^"]*)"([^>]*)>([^<]+)</#', $head, $found, PREG_SET_ORDER);

        return array_map(fn (array $match): array => [$match[1], $match[3], str_ends_with($match[2], ' hidden')], $found);
    }
}
