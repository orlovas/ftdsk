<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Http\GuestLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * D-320: nuoroda „Pranešti“ / „Report“ visų svečio puslapių apačioje, išskyrus užblokuotą galeriją.
 */
class GuestReportLinkTest extends TestCase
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

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function guestPages(): array
    {
        return [
            'show (lt)' => ['show', 'lt', 'Pranešti'],
            'show (en)' => ['show', 'en', 'Report'],
            'show empty (lt)' => ['empty', 'lt', 'Pranešti'],
            'show empty (en)' => ['empty', 'en', 'Report'],
            'photo (lt)' => ['photo', 'lt', 'Pranešti'],
            'photo (en)' => ['photo', 'en', 'Report'],
            'locked (lt)' => ['locked', 'lt', 'Pranešti'],
            'locked (en)' => ['locked', 'en', 'Report'],
            'closed (lt)' => ['closed', 'lt', 'Pranešti'],
            'closed (en)' => ['closed', 'en', 'Report'],
        ];
    }

    #[DataProvider('guestPages')]
    public function test_guest_page_shows_report_link_with_page_url(string $page, string $locale, string $label): void
    {
        $target = match ($page) {
            'show' => $this->openShowUrl(),
            'empty' => $this->urlOf($this->album),
            'photo' => $this->photoUrlOf($this->ready('a.jpg')),
            'locked' => $this->lockedUrl(),
            'closed' => $this->closedUrl(),
        };

        $expectedStatus = $page === 'closed' ? 403 : 200;
        $expectedHref = route('report', ['url' => $target]);

        $this->withCookie(GuestLocale::cookieName(), $locale)
            ->get($target)
            ->assertStatus($expectedStatus)
            ->assertSee('href="'.e($expectedHref).'"', false)
            ->assertSee('>'.$label.'</a>', false);
    }

    #[DataProvider('blockedLocales')]
    public function test_blocked_gallery_has_no_report_link(string $locale): void
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Priežastis.'])->save();

        $this->withCookie(GuestLocale::cookieName(), $locale)
            ->get($this->urlOf($this->album))
            ->assertStatus(451)
            ->assertDontSee('/pranesti')
            ->assertDontSee('Pranešti')
            ->assertDontSee('Report');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function blockedLocales(): array
    {
        return [
            'lt' => ['lt'],
            'en' => ['en'],
        ];
    }

    private function openShowUrl(): string
    {
        $this->ready('a.jpg');

        return $this->urlOf($this->album);
    }

    private function lockedUrl(): string
    {
        $this->ready('a.jpg');
        $this->album->forceFill([
            'access_mode' => AccessMode::Password,
            'password_hash' => Hash::make('slaptas'),
        ])->save();

        return $this->urlOf($this->album);
    }

    private function closedUrl(): string
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();

        return $this->urlOf($this->album);
    }
}
