<?php

namespace Tests\Feature\Lang;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\Support\GalleryFixtures;
use Tests\Support\LithuanianLeftovers;
use Tests\TestCase;

/**
 * D-331 (LOC5): kabineto ekranai ir klaidų puslapiai, kai accounts.locale = 'en': nei lietuviškų raidžių, nei žodžių,
 * nei neišverstų raktų. Bandymo duomenys be diakritikų.
 */
class EnglishCabinetTest extends TestCase
{
    use GalleryFixtures;
    use LithuanianLeftovers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        $this->account->forceFill(['locale' => 'en'])->save();
        $this->album->forceFill(['title' => 'Wedding'])->save();
        $this->ready('a.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function screens(): array
    {
        $album = ['album' => $this->album->id];

        return [
            route('app.albums'),
            route('app.albums.create'),
            route('app.albums.show', $album),
            route('app.albums.share', $album),
            route('app.albums.details', $album),
            route('app.albums.photos', $album),
            route('app.albums.trash', $album),
            route('app.albums.delete', $album),
            route('app.albums.access', $album),
            route('app.albums.guests', $album),
            route('app.albums.cover', $album),
            route('app.albums.order', $album),
            route('app.albums.raw', $album),
            route('app.profile'),
            route('app.trash'),
            route('app.slug'),
            route('app.lightroom'),
            route('app.devices'),
        ];
    }

    public function test_every_cabinet_screen_is_english(): void
    {
        $problems = [];

        foreach ($this->screens() as $url) {
            $response = $this->asDevice($this->ownerDevice)->get($url);
            $content = (string) $response->getContent();

            if ($response->getStatusCode() >= 500) {
                $problems[] = $url.': status '.$response->getStatusCode();
            }

            // Kai kurie adresai grąžina JSON (pvz., /share būsena): HTML žymės tikrinamos tik puslapiams.
            if (str_starts_with(ltrim($content), '<') && ! str_contains($content, '<html lang="en"')) {
                $problems[] = $url.': page is not <html lang="en">';
            }

            foreach ($this->lithuanianLeftovers($content) as $found) {
                $problems[] = $url.': '.$found;
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_the_album_list_and_navigation_use_english_words(): void
    {
        $this->asDevice($this->ownerDevice)->get(route('app.albums'))
            ->assertOk()
            ->assertSeeText('Albums')
            ->assertSeeText('Wedding');
    }

    public function test_a_stranger_album_gives_the_english_not_found_page(): void
    {
        $stranger = $this->signIn();
        $this->accountOf($stranger)->forceFill(['locale' => 'en'])->save();

        $response = $this->asDevice($stranger)->get(route('app.albums.details', ['album' => $this->album->id]))->assertNotFound();

        $response->assertSeeText('Page not found');
        $this->assertSame([], $this->lithuanianLeftovers((string) $response->getContent()));
    }

    public function test_the_error_pages_are_english(): void
    {
        App::setLocale('en');

        foreach (['403', '404', '419', '429', '500'] as $code) {
            $html = view('errors.'.$code)->render();

            $this->assertSame([], $this->lithuanianLeftovers($html), $code);
            $this->assertStringNotContainsString('ftdsk.errors.', $html, $code);
        }
    }
}
