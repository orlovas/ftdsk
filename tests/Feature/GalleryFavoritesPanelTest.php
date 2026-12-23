<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Atrankos juosta galerijos apačioje: kur ji stovi žymėjime ir kad be scenarijaus joje nieko nesimato. Kaip ji veikia,
 * tikrina naršyklė: tests/browser/favorites.mjs.
 */
class GalleryFavoritesPanelTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        $this->photo = $this->ready('a.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_without_the_script_everything_in_the_panel_and_the_hint_are_hidden(): void
    {
        $html = $this->html($this->urlOf($this->album));
        // Skaidrių peržiūra <main> padaro inert: juosta jame, todėl po ja nepasiekiama.
        $main = substr($html, 0, (int) strpos($html, '</main>'));

        foreach (['favorites-bar', 'favorites-row', 'favorites-done', 'favorites-progress', 'favorites-hint', 'favorites-list'] as $id) {
            $this->assertMatchesRegularExpression('/id="'.$id.'" hidden>/', $main);
        }
        $this->assertStringContainsString('id="favorites-panel"', $main);
        $this->assertStringNotContainsString('has-picks', $html);
    }

    #[DataProvider('locales')]
    public function test_the_hint_and_the_panel_texts_follow_the_language(string $locale, string $hint, string $marked, string $limit): void
    {
        $html = $this->withCookie(GuestLocale::cookieName(), $locale)->html($this->urlOf($this->album));

        $this->assertStringContainsString('id="favorites-hint" hidden>'.$hint.'</p>', $html);
        preg_match('#<script type="application/json" id="favorites-config">(.*?)</script>#s', $html, $found);
        $texts = json_decode($found[1], true, flags: JSON_THROW_ON_ERROR)['texts'];
        $this->assertSame([$marked, $limit], [$texts['marked'], $texts['limit_full']]);
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function locales(): array
    {
        return [
            'lt' => ['lt', 'Patikusias nuotraukas pažymėk širdele.', 'Pažymėta: :count', 'Jau pažymėta :limit iš :limit. Nuimk vieną širdelę, kad pažymėtum kitą.'],
            'en' => ['en', 'Tap the heart on the photos you like.', 'Marked: :count', 'You have marked :limit of :limit. Remove one heart to mark another photo.'],
        ];
    }

    public function test_the_photo_page_keeps_only_the_message_bar(): void
    {
        $html = $this->html($this->photoUrlOf($this->photo));

        $this->assertStringContainsString('id="favorites-bar" hidden', $html);
        $this->assertStringNotContainsString('favorites-panel', $html);
        $this->assertStringNotContainsString('favorites-hint', $html);
    }

    private function html(string $url): string
    {
        return (string) $this->get($url)->assertOk()->getContent();
    }
}
