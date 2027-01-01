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

    /** Klasės ir žymos, kurių ieško ftdsk.css ir scriptai; tests/browser/menu.mjs žymėjimą tik atkartoja. */
    public function test_the_header_carries_what_the_styles_and_scripts_look_for(): void
    {
        $html = (string) $this->screen()->assertOk()->getContent();

        foreach ([
            'class="bar bar--cabinet"', 'bar__brand', 'bar__nav', 'bar__crumbs', 'bar__crumb', 'bar__album', 'bar__title', 'bar__account', 'bar__initials', 'bar__menu',
            'data-pop-open="album-picker"', 'data-pop-open="account-menu"', 'picker__search', 'data-album-search', 'data-album-row', 'picker__cover', 'data-album-none', 'data-theme-toggle',
        ] as $hook) {
            $this->assertStringContainsString($hook, $html, $hook);
        }
    }

    /** Naujas viršus – tik kabinete: kitas puslapis su „nav“ sekcija (administravimas) lieka kaip buvęs. */
    public function test_another_layout_with_navigation_keeps_the_old_header(): void
    {
        $this->blade("@extends('layouts.app') @section('title', 'x') @section('nav') <a class=\"link\">x</a> @endsection")
            ->assertSee('bar__nav', false)
            ->assertDontSee('bar--cabinet', false);
    }

    public function test_initials_keep_whole_letters_and_ignore_apostrophes(): void
    {
        $this->assertSame('TS', CabinetNav::initials('Tom Smith'));
        $this->assertSame('TS', CabinetNav::initials("Tom's Studio"));
        $this->assertSame('OP', CabinetNav::initials('ona.petraitiene@example.test'));
        $this->assertSame("S\u{30C}", CabinetNav::initials("s\u{30C}aru\u{304}nas"));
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
