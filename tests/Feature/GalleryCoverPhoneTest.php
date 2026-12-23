<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Viršelis telefone: kurį vaizdą pasirenka šablonas pagal nuotraukos proporciją ir kad užrašas ant jo nekartoja antraštės
 * skaitytuvui. Kaip jis atrodo, tikrina naršyklė: tests/browser/cover-phone.mjs. Kuri nuotrauka – viršelis: AlbumCoverTest.
 */
class GalleryCoverPhoneTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    #[DataProvider('photos')]
    public function test_the_proportions_of_the_photo_choose_the_view(int $width, int $height, string $class, bool $link): void
    {
        $photo = $this->ready('a.jpg', $width, $height);
        $cover = $this->cover();

        $this->assertStringStartsWith('<header class="cover '.$class.'" data-cover-id="'.$photo->id.'"', $cover);
        $this->assertSame($link, str_contains($cover, '<a class="link cover__down" href="#photos">Nuotraukos ↓</a>'));
    }

    /** @return array<string, array{int, int, string, bool}> */
    public static function photos(): array
    {
        return [
            'tall' => [4000, 6000, 'cover--fill', false],
            'wide' => [6000, 4000, 'cover--whole', true],
            'square' => [5000, 5000, 'cover--whole', true],
        ];
    }

    public function test_the_name_on_the_cover_is_not_a_second_heading_and_is_hidden_from_screen_readers(): void
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['shot_on' => '2026-12-12'])->save();
        $cover = $this->cover();

        $this->assertMatchesRegularExpression('#<div aria-hidden="true">\s*<p class="cover__title display-font">Vestuvės</p>\s*<p class="cover__facts">2026-12-12 · 1 nuotrauka</p>\s*</div>#', $cover);
        // Nuoroda – už paslėptos dalies: ji turi likti pasiekiama.
        $this->assertGreaterThan(strpos($cover, '</div>'), strpos($cover, 'cover__down'));
        $this->assertSame(1, substr_count($this->page(), '<h1'));
    }

    public function test_without_a_date_there_is_only_the_count_and_the_link_leads_to_the_gallery_in_both_languages(): void
    {
        $this->ready('a.jpg');
        $this->assertStringContainsString('<p class="cover__facts">1 nuotrauka</p>', $this->cover());
        $this->assertStringContainsString('<main class="gallery__main" id="photos">', $this->page());

        $this->withCookie(GuestLocale::cookieName(), 'en');
        $this->assertStringContainsString('<p class="cover__facts">1 photo</p>', $this->cover());
        $this->assertStringContainsString('href="#photos">Photos ↓</a>', $this->cover());
    }

    private function page(): string
    {
        return (string) $this->get($this->urlOf($this->album))->assertOk()->getContent();
    }

    private function cover(): string
    {
        $this->assertSame(1, preg_match('#<header class="cover.*?</header>#s', $this->page(), $found));

        return $found[0];
    }
}
