<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\Plan;
use App\Models\Guest;
use App\Models\Photo;
use App\Services\RawTransitions;
use App\Support\BlockedText;
use App\Support\DisplayTime;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Fotografo albumo ekranas (app.albums.photos): skyriai, „?section=“, antraštės būsenos ir nuorodos.
 */
class AlbumScreenTest extends TestCase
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

    public function test_photos_are_grouped_by_section_and_the_address_narrows_to_one(): void
    {
        [$loose, $ceremony, $party] = [$this->ready('a.jpg'), $this->ready('Ceremonija/b.jpg'), $this->ready('Vakarėlis/c.jpg')];

        $this->screen()->assertOk()
            ->assertSeeInOrder([$loose->id, 'Ceremonija', $ceremony->id, 'Vakarėlis', $party->id])
            ->assertSee(__('ftdsk.albums.screen.no_section'))
            ->assertSee(__('ftdsk.albums.order.sections'))
            ->assertSee('>b.jpg</span>', false);

        $this->screen(['section' => 'Vakarėlis'])->assertOk()
            ->assertSee($this->tile($party), false)->assertDontSee($this->tile($loose), false)->assertDontSee($this->tile($ceremony), false);
        $this->screen(['section' => ''])->assertOk()
            ->assertSee($this->tile($loose), false)->assertDontSee($this->tile($party), false);
        $this->screen(['section' => 'Nėra tokio'])->assertNotFound();
        $this->get(route('app.albums.photos', ['album' => $this->album->id]).'?section[]=Ceremonija')->assertNotFound();
    }

    public function test_a_folder_whose_name_ends_with_a_space_can_still_be_opened(): void
    {
        $photo = $this->ready('Ceremonija /a.jpg');

        $this->screen(['section' => 'Ceremonija '])->assertOk()->assertSee($this->tile($photo), false);

        $twin = $this->ready('Ceremonija/b.jpg');

        $this->screen(['section' => 'Ceremonija '])->assertOk()->assertSee($this->tile($photo), false)->assertDontSee($this->tile($twin), false);
        $this->screen(['section' => 'Ceremonija'])->assertOk()->assertSee($this->tile($twin), false)->assertDontSee($this->tile($photo), false);
    }

    public function test_without_folders_there_are_no_sections_and_no_section_order(): void
    {
        $this->ready('a.jpg');

        $this->screen()->assertOk()
            ->assertDontSee(__('ftdsk.albums.screen.no_section'))
            ->assertDontSee(__('ftdsk.albums.order.sections'));
        $this->screen(['section' => ''])->assertOk()
            ->assertSee('<h2 class="album__heading">'.__('ftdsk.albums.screen.all_photos').'</h2>', false);
    }

    public function test_an_empty_album_offers_only_adding_photos(): void
    {
        $this->screen()->assertOk()
            ->assertSee(__('ftdsk.albums.photos.empty'))
            ->assertSee($this->uploadLink(), false)
            ->assertDontSee($this->urlOf($this->album))
            ->assertDontSee('<img', false)
            ->assertDontSee('name="photos[]"', false);
    }

    public function test_the_guest_link_is_offered_only_when_a_guest_can_get_in(): void
    {
        $this->ready('a.jpg');
        $link = 'href="'.$this->urlOf($this->album).'"';

        $this->screen()->assertOk()->assertSee($link, false)->assertSee(__('ftdsk.share.state.published'));

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->screen()->assertOk()->assertDontSee($link, false)->assertSee(__('ftdsk.share.state.closed'));

        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas-zodis'),
            'temp_password_expires_at' => now()->subMinute(),
        ])->save();
        $this->screen()->assertOk()->assertDontSee($link, false);

        $this->album->forceFill(['access_mode' => AccessMode::Open, 'published_at' => null])->save();
        $this->screen()->assertOk()->assertDontSee($link, false);
    }

    public function test_photos_still_processing_or_failed_are_counted_after_the_status(): void
    {
        $this->ready('a.jpg');
        $this->accepted('b.jpg');
        $this->transitions->reject($this->accepted('c.jpg'), 'type');

        $this->screen()->assertOk()->assertSee(implode(' ', [
            __('ftdsk.share.state.updating'),
            __('ftdsk.albums.screen.processing', ['count' => 1]),
            __('ftdsk.albums.problems', ['count' => 1]),
        ]));
    }

    public function test_a_blocked_album_shows_the_reason_and_keeps_only_the_photos(): void
    {
        $photo = $this->ready('a.jpg');
        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'pranešimas'])->save();

        $this->screen()->assertOk()
            ->assertSee(BlockedText::owner($this->album))
            ->assertSee(__('ftdsk.blocked.label').'.')
            ->assertSee('value="'.$photo->id.'"', false)
            ->assertSee(__('ftdsk.albums.photos.delete'))
            ->assertDontSee($this->urlOf($this->album))
            ->assertDontSee($this->uploadLink(), false);
    }

    public function test_the_number_of_queries_does_not_grow_with_photos_sections_or_guests(): void
    {
        $this->ready('A/a.jpg');
        $this->guest('pirmas@example.test', [$this->ready('g.jpg')]);
        $few = $this->queries();

        foreach (['B/b.jpg', 'C/c.jpg', 'C/d.jpg', 'e.jpg'] as $name) {
            $this->guest($name.'@example.test', [$this->ready($name)]);
        }

        $this->assertSame($few, $this->queries());
    }

    public function test_the_phone_header_links_to_the_list_and_names_the_access(): void
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['access_mode' => AccessMode::Open])->save();

        $this->screen()->assertOk()
            ->assertSee('href="'.route('app.albums').'">'.__('ftdsk.albums.screen.back').'</a>', false)
            ->assertSee('<span class="album__narrow">'.AccessMode::Open->label().' · </span>', false)
            ->assertSee('--album-row: '.config('ftdsk.album_screen.row').'px', false)
            ->assertSee('--album-row-phone: '.config('ftdsk.album_screen.row_phone').'px', false);
    }

    public function test_the_screen_carries_what_the_phone_uses(): void
    {
        $this->ready('a.jpg');

        $this->screen()->assertOk()
            ->assertSee('viewport-fit=cover', false)
            ->assertSee('data-album-send', false)
            ->assertSee('data-album-mark', false)
            ->assertSee('data-album-sheet-open', false)
            ->assertSee('data-album-sheet ', false)
            ->assertSee('data-album-copy="album-url"', false)
            ->assertSee('data-album-copy="album-message"', false)
            ->assertSee(__('ftdsk.albums.screen.copy_client_text'));

        // Kitų puslapių žyma nepasikeitė.
        $this->get(route('app.albums'))->assertOk()->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1">', false);
    }

    public function test_guests_are_listed_with_their_counts_and_hearts_are_on_the_photos(): void
    {
        $this->freezeTime();
        [$first, $second] = [$this->ready('a.jpg'), $this->ready('Ceremonija/b.jpg')];
        $this->screen()->assertOk()->assertSee(__('guests.none'))->assertDontSee('album__hearts', false);

        $ona = $this->guest('ona@example.test', [$first, $second], ['pick_limit' => 30]);
        $this->guest('jonas@example.test', [$first], ['submitted_at' => now()]);

        $this->screen()->assertOk()
            ->assertSeeInOrder(['ona@example.test', '>2</span> / 30</span>', __('ftdsk.albums.screen.choosing'), 'jonas@example.test'], false)
            ->assertSee(route('app.albums.photos', ['album' => $this->album->id, 'guest' => $ona->id]))
            ->assertSee(__('guests.submitted', ['when' => DisplayTime::format(now())]))
            ->assertDontSee(__('guests.none'))
            ->assertSeeInOrder([$first->id, 'album__hearts', ' 2</span>', $second->id, 'album__hearts', ' 1</span>'], false);
    }

    public function test_a_guest_filter_shows_only_what_that_guest_marked_and_their_file_names(): void
    {
        [$first, $second, $third] = [$this->ready('a.jpg'), $this->ready('Ceremonija/b.jpg'), $this->ready('c.jpg')];
        $ona = $this->guest('ona@example.test', [$first, $second]);
        $none = $this->guest('niekas@example.test', []);

        $this->screen(['guest' => $ona->id])->assertOk()
            ->assertSee($this->tile($first), false)->assertSee($this->tile($second), false)->assertDontSee($this->tile($third), false)
            ->assertSee(__('ftdsk.albums.screen.marked_by', ['email' => 'ona@example.test']))
            ->assertSee('id="album-file-names">a.jpg, b.jpg</p>', false);
        $this->screen(['guest' => $none->id])->assertOk()
            ->assertSee(__('ftdsk.albums.screen.guest_empty'))
            ->assertDontSee($this->tile($first), false)->assertDontSee('name="confirm"', false);
    }

    public function test_marks_on_deleted_or_unprepared_photos_are_not_called_no_marks(): void
    {
        $this->ready('z.jpg');
        $gone = $this->ready('a.jpg');
        $waiting = $this->accepted('b.jpg');
        $deleted = $this->guest('istrinta@example.test', [$gone]);
        $pending = $this->guest('ruosiama@example.test', [$waiting]);
        $this->transitions->delete($this->album, [$gone->id]);

        $this->screen(['guest' => $deleted->id])->assertOk()
            ->assertSee(__('guests.deleted', ['count' => 1]))->assertDontSee(__('ftdsk.albums.screen.guest_empty'));
        $this->screen(['guest' => $pending->id])->assertOk()
            ->assertSee('<p class="muted">'.__('ftdsk.albums.screen.processing', ['count' => 1]).'</p>', false)
            ->assertDontSee(__('ftdsk.albums.screen.guest_empty'));
    }

    public function test_an_unknown_guest_or_a_guest_of_another_album_is_not_found(): void
    {
        $this->ready('a.jpg');
        $foreign = $this->publishedAlbum('Kitas')->guests()->create(['email' => 'kitas@example.test']);

        $this->screen(['guest' => $foreign->id])->assertNotFound();
        $this->screen(['guest' => 'nera'])->assertNotFound();
        $this->get(route('app.albums.photos', ['album' => $this->album->id]).'?guest[]=x')->assertNotFound();
    }

    /**
     * @param  list<Photo>  $marked
     * @param  array<string, mixed>  $attributes
     */
    private function guest(string $email, array $marked, array $attributes = []): Guest
    {
        $guest = $this->album->guests()->create(['email' => $email]);
        $guest->forceFill($attributes)->save();

        foreach ($marked as $photo) {
            DB::table('guest_marks')->insert(['guest_id' => $guest->id, 'photo_id' => $photo->id]);
        }

        return $guest;
    }

    public function test_another_photographer_does_not_see_the_screen(): void
    {
        $this->ready('A/a.jpg');

        $this->asDevice($this->signIn())
            ->get(route('app.albums.photos', ['album' => $this->album->id, 'section' => 'A']))
            ->assertNotFound();
    }

    /** Nuotraukos plytelė tinklelyje; vien id yra ir viršelio miniatiūros adrese. */
    private function tile(Photo $photo): string
    {
        return 'value="'.$photo->id.'"';
    }

    public function test_the_settings_show_what_is_set_and_lead_to_the_pages(): void
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['access_mode' => AccessMode::Open, 'download_pin_encrypted' => '4821'])->save();

        $screen = $this->screen()->assertOk()->assertSee('<dd>4821</dd>', false)->assertSee('<span class="small">a.jpg</span>', false)
            ->assertSee($this->urlOf($this->album))->assertSee('data-theme-switch', false);

        // Tik nustatymų kolona: „guests“ nuoroda yra ir kairėje.
        $settings = strstr((string) $screen->getContent(), '<aside class="album__settings"');
        foreach (['access', 'guests', 'cover', 'details', 'delete'] as $page) {
            $this->assertStringContainsString('href="'.route('app.albums.'.$page, ['album' => $this->album->id]), $settings);
        }
        $this->assertStringContainsString(route('app.albums.access', ['album' => $this->album->id]).'#pin"', $settings);
        $this->assertStringContainsString('<dd>'.__('guests.ask.'.$this->album->guest_email_ask->value).'</dd>', $settings);
        $this->assertMatchesRegularExpression('#<textarea[^>]+id="album-message"[^>]*>[^<]*'.preg_quote($this->urlOf($this->album), '#').'#', $settings);
        $this->assertStringNotContainsString(__('ftdsk.raw.link'), $settings);

        $this->album->forceFill(['access_mode' => AccessMode::Closed, 'download_pin_encrypted' => null])->save();
        $this->screen()->assertOk()->assertSee(__('pin.off'))->assertDontSee('album-message', false);
    }

    public function test_the_raw_row_counts_uploaded_files(): void
    {
        $this->ready('a.jpg');
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $raw = $this->app->make(RawTransitions::class)->startUpload($this->album, 'IMG_1.CR3', 500, now()->addHour());
        $link = 'href="'.route('app.albums.raw', ['album' => $this->album->id]).'"';

        $this->screen()->assertOk()->assertSee($link, false)->assertSee('<dd>'.__('ftdsk.albums.screen.raw_none').'</dd>', false);

        $raw->forceFill(['uploaded_at' => now()])->save();
        $this->screen()->assertOk()->assertSee('<dd>'.__('ftdsk.albums.screen.raw_count', ['count' => 1]).'</dd>', false);
    }

    public function test_a_missing_email_is_asked_for_next_to_the_status_that_mentions_it(): void
    {
        $this->ready('a.jpg');
        $this->screen()->assertOk()->assertDontSee(__('ftdsk.share.add_email'));

        $this->account->forceFill(['email' => null])->save();
        $this->album->forceFill(['published_at' => null])->save();
        $this->screen()->assertOk()->assertSee(__('ftdsk.share.state.needs_email'))->assertSee(__('ftdsk.share.add_email'));
    }

    public function test_the_list_and_back_links_lead_to_the_screen_only_when_there_is_something_to_show(): void
    {
        $album = ['album' => $this->album->id];
        $screen = 'href="'.route('app.albums.photos', $album).'"';
        $upload = 'href="'.route('app.albums.show', $album).'"';
        // RAW puslapis – tik ftdsk+.
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $pages = ['access', 'cover', 'delete', 'details', 'guests', 'order', 'raw', 'trash'];
        $check = function (string $wanted, string $other) use ($album, $pages): void {
            foreach ($pages as $page) {
                $this->asDevice($this->ownerDevice)->get(route('app.albums.'.$page, $album))->assertOk()->assertSee($wanted, false)->assertDontSee($other, false);
            }
        };

        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertOk()->assertSee($upload, false)->assertDontSee($screen, false);
        $check($upload, $screen);

        $this->ready('a.jpg');
        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertOk()->assertSee($screen, false)->assertSee($upload, false);
        $check($screen, $upload);

        $this->accepted('b.jpg');
        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertSee($screen, false);
        $this->transitions->startUpload($this->album, new DeclaredFile('c.jpg', 10), now()->addHour());
        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertDontSee($screen, false);
        $check($upload, $screen);
    }

    private function queries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->screen()->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /** @param array<string, string> $query */
    private function screen(array $query = []): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->get(route('app.albums.photos', ['album' => $this->album->id] + $query));
    }

    private function uploadLink(): string
    {
        return 'href="'.route('app.albums.show', ['album' => $this->album->id]).'"';
    }

    public function test_the_address_can_be_copied_unless_the_gallery_is_blocked(): void
    {
        $this->ready('a.jpg');
        $address = 'id="album-url" value="'.$this->urlOf($this->album).'"';

        // Uždarytą galeriją svečias neatvers, bet adresą fotografas turi turėti – kaip įkėlimo ekrane.
        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->screen()->assertOk()->assertSee($address, false)->assertSee(__('ftdsk.share.copy_link'));

        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->screen()->assertOk()->assertDontSee($address, false)->assertDontSee(__('ftdsk.share.copy_link'));
    }

    /** Be šių kabliukų album.js tyliai nieko nedarytų; ką jis daro su jais, tikrina tests/browser/album.mjs. */
    public function test_the_script_and_everything_it_looks_for_is_on_the_screen(): void
    {
        $guest = $this->guest('ona@example.test', [$this->ready('a.jpg')]);

        $html = (string) $this->screen(['guest' => $guest->id])->assertOk()->getContent();

        foreach ([
            '<script src="'.asset('js/album.js'),
            'data-album-copy="album-url"', 'id="album-url"',
            'data-album-copy="album-message"', 'id="album-message"',
            'data-album-copy="album-file-names"', 'id="album-file-names"',
            'data-album-files', 'data-album-size', 'data-album-toggle',
            'data-album-notice data-idle', 'data-album-said',
            '<script src="'.asset('js/album-select.js'), 'data-album-grid', 'data-corner="38"', 'data-album-selection', 'data-album-count', 'data-album-clear',
            'data-album-delete', 'data-album-action', 'data-album-move="start"', 'data-album-move="end"', 'data-album-cover-set',
            '<script src="'.asset('js/album-viewer.js'), 'data-album-viewer', 'data-view=', 'data-move-url=', 'data-order-url=', 'data-cover-url=', 'data-album-number="total"', 'data-album-cover', 'data-restore-url=', 'data-undo="10"',
            'data-album-section-open', 'data-album-section-dialog', 'data-album-section-close', 'data-album-section-new', 'data-section-url=', 'data-section-undo-url=', 'data-moved=', 'data-already=',
        ] as $hook) {
            $this->assertStringContainsString($hook, $html, $hook);
        }
        // Tvarkos pasirinkimas – tik visose nuotraukose: svečio atrankoje jo nėra.
        $this->assertStringNotContainsString('data-album-mode', $html);
        $this->screen()->assertSee('data-album-mode', false);

        // Be adreso nėra ko kopijuoti.
        $this->account->forceFill(['slug' => null])->save();
        $this->screen()->assertOk()->assertDontSee('data-album-copy="album-url"', false);
    }
}
