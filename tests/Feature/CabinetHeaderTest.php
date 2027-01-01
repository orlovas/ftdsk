<?php

namespace Tests\Feature;

use App\Http\Composers\CabinetNav;
use App\Services\AlbumCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Kabineto viršutinė eilutė: albumo pasirinkimas ir paskyros meniu (app/_nav). Kaip langai atsidaro, tikrina
 * tests/browser/popover.mjs ir menu.mjs.
 */
class CabinetHeaderTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        $this->ready('a.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_the_album_screen_offers_the_other_albums_of_the_account_only(): void
    {
        $mine = $this->album;
        $second = $this->album = $this->publishedAlbum('Krikštynos');
        $trashed = $this->publishedAlbum('Ištrintas');
        $trashed->forceFill(['trashed_at' => now()])->save();
        $foreign = app(AlbumCreator::class)->createDraft($this->accountOf($this->signIn()), 'Svetimas');
        $this->album = $mine;

        $picker = $this->picker($this->screen());

        $this->assertMatchesRegularExpression('#data-album-row="'.$mine->title.'"\s+aria-current="true"#', $picker);
        $this->assertStringContainsString('data-album-row="Krikštynos"', $picker);
        $this->assertStringContainsString(route('app.albums.show', ['album' => $second->id]), $picker);
        $this->assertStringNotContainsString($trashed->id, $picker);
        $this->assertStringNotContainsString($foreign->id, $picker);
        $this->assertStringNotContainsString('Svetimas', $picker);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_albums(): void
    {
        $mine = $this->album;
        $one = $this->queries();

        foreach (['Krikštynos', 'Gimtadienis', 'Portretai'] as $title) {
            $this->album = $this->publishedAlbum($title);
            $this->ready($title.'.jpg');
        }
        $this->album = $mine;

        $this->assertSame($one, $this->queries());
    }

    public function test_an_album_settings_page_only_links_back_to_its_album(): void
    {
        $this->asDevice($this->ownerDevice)->get(route('app.albums.access', ['album' => $this->album->id]))->assertOk()
            ->assertSee('<span class="bar__title">'.$this->album->title.'</span></a>', false)
            ->assertDontSee('id="album-picker"', false);
    }

    public function test_signing_out_revokes_this_device_and_its_cookie_stops_working(): void
    {
        $page = $this->asDevice($this->ownerDevice)->get(route('app.profile'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<form method="POST" action="([^"]+/devices/[^"]+/revoke)">\s*<input type="hidden" name="_token"#', $page, $found));

        $this->asDevice($this->ownerDevice)->post($found[1])->assertRedirect(route('home'));

        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertUnauthorized();
    }

    public function test_an_account_without_email_is_not_offered_to_sign_out(): void
    {
        $this->account->forceFill(['email' => null])->save();

        $this->asDevice($this->ownerDevice)->get(route('app.profile'))->assertOk()
            ->assertSee('id="account-menu"', false)
            ->assertDontSee(__('ftdsk.nav.sign_out'));
    }

    public function test_the_account_button_shows_initials(): void
    {
        $this->assertSame('TF', CabinetNav::initials('tomas foto studija'));
        $this->assertSame('Š', CabinetNav::initials('šviesa@foto.lt'));
        $this->assertSame('', CabinetNav::initials('  —  '));
    }

    private function screen(): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->get(route('app.albums.photos', ['album' => $this->album->id]))->assertOk();
    }

    private function picker(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('#id="album-picker".*?data-album-none#s', $response->getContent(), $found));

        return $found[0];
    }

    private function queries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->screen();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
