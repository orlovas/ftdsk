<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\GuestEmailAsk;
use App\Enums\Plan;
use App\Enums\ZipVariant;
use App\Models\Guest;
use App\Models\GuestDownload;
use App\Models\Photo;
use App\Models\Preview;
use App\Models\ZipPart;
use App\Services\RawTransitions;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Fotografo nustatymas „el. paštas prieš atsisiuntimą“ (guest_email_ask = download, docs/favorites.md): be pasisakiusio
 * svečio nėra nei originalo, nei web dydžio, nei ZIP, nei RAW; kiti režimai nepakito.
 */
class GuestDownloadAskTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    private ZipPart $part;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->uploaded('IMG_1.jpg');
        $this->withWebSize($this->photo);
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
        $this->part = app(ZipReconciler::class)->reconcile($this->album)->firstOrFail(fn (ZipPart $part): bool => $part->variant === ZipVariant::Original);
        app(ZipPartBuilder::class)->build($this->part);
        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Download])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_a_browser_without_a_named_address_is_sent_to_the_gallery_with_the_page_it_wanted(): void
    {
        $back = $this->urlOf($this->album);

        foreach ([
            $this->downloadUrlOf($this->photo),
            route('gallery.photo.web', $this->address(['photo' => $this->photo->id])),
            route('gallery.zip', $this->address()),
            route('gallery.zip.download', $this->address(['part' => $this->part->id])),
        ] as $wanted) {
            $response = $this->get($wanted)->assertRedirect($back)->assertSessionHas('guest_email_required', parse_url($wanted, PHP_URL_PATH));
            // Nuoroda su sesijos žyma vienam žmogui: jokios talpyklos.
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        }

        $this->assertNothingTaken();
    }

    public function test_a_script_without_a_named_address_gets_a_json_error(): void
    {
        foreach ([
            $this->downloadUrlOf($this->photo),
            route('gallery.photo.web', $this->address(['photo' => $this->photo->id])),
            route('gallery.zip', $this->address()),
            route('gallery.zip.download', $this->address(['part' => $this->part->id])),
        ] as $wanted) {
            $this->getJson($wanted)->assertForbidden()
                ->assertJsonPath('error', 'download_email_required')
                ->assertJsonMissingPath('url')
                ->assertSessionMissing('guest_email_required');
        }

        // Ir neegzistuojanti nuotrauka be adreso gauna tą patį atsakymą, o ne 404: adresas klausiamas pirmiau.
        $this->getJson(route('gallery.photo.download', $this->address(['photo' => str_repeat('0', 26)])))
            ->assertForbidden()->assertJsonPath('error', 'download_email_required');

        $this->assertNothingTaken();
    }

    public function test_the_state_tells_the_script_that_the_address_is_asked_before_downloading(): void
    {
        $this->getJson(route('gallery.favorites', $this->address()))->assertOk()->assertJsonPath('ask', 'download');
    }

    public function test_after_naming_an_address_every_download_passes_and_is_recorded(): void
    {
        $this->identify();

        $this->get($this->downloadUrlOf($this->photo))->assertRedirect()->assertSessionMissing('guest_email_required');
        $this->getJson($this->downloadUrlOf($this->photo))->assertOk()->assertJsonStructure(['url', 'name', 'type']);
        $this->get(route('gallery.photo.web', $this->address(['photo' => $this->photo->id])))->assertRedirect();
        $this->get(route('gallery.zip', $this->address()))->assertOk();
        $this->get(route('gallery.zip.download', $this->address(['part' => $this->part->id])))->assertRedirect();

        $this->assertEqualsCanonicalizing(
            [['photo', $this->photo->id], ['web', $this->photo->id], ['zip', null]],
            GuestDownload::query()->get()->map(fn (GuestDownload $record): array => [$record->kind, $record->photo_id])->all(),
        );
    }

    public function test_a_guest_the_photographer_deleted_is_asked_again(): void
    {
        $this->identify();
        Guest::query()->delete();

        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden()->assertJsonPath('error', 'download_email_required');
    }

    public function test_a_raw_file_needs_a_named_address_too(): void
    {
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $this->album->forceFill(['raw_for_guests' => true, 'access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $raws = app(RawTransitions::class);
        $raw = $raws->startUpload($this->album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($raw->original_key, 500);
        $raws->markVerified($raws->confirmUpload($raw), str_repeat('a', 64));
        $issued = $this->originals->downloadUrlsIssued;

        $this->getJson(route('gallery.raw.files', $this->address()))->assertForbidden()->assertJsonPath('error', 'download_email_required');
        $this->getJson(route('gallery.raw.download', $this->address(['raw' => $raw->id])))->assertForbidden()->assertJsonPath('error', 'download_email_required');
        $this->get(route('gallery.raw', $this->address()))->assertRedirect($this->urlOf($this->album));
        $this->assertSame($issued, $this->originals->downloadUrlsIssued);
        $this->assertDatabaseCount('guest_downloads', 0);

        $this->identify();

        $this->getJson(route('gallery.raw.files', $this->address()))->assertOk();
        $this->getJson(route('gallery.raw.download', $this->address(['raw' => $raw->id])))->assertOk()->assertJsonStructure(['url']);
        $this->assertSame(['raw', $raw->id], [GuestDownload::query()->sole()->kind, GuestDownload::query()->sole()->raw_file_id]);
    }

    public function test_the_other_modes_do_not_ask_before_downloading(): void
    {
        foreach ([GuestEmailAsk::Action, GuestEmailAsk::Entry] as $ask) {
            $this->album->forceFill(['guest_email_ask' => $ask])->save();

            $this->get($this->downloadUrlOf($this->photo))->assertRedirect()->assertSessionMissing('guest_email_required');
            $this->getJson($this->downloadUrlOf($this->photo))->assertOk();
            $this->get(route('gallery.zip', $this->address()))->assertOk();
        }

        $this->assertDatabaseCount('guest_downloads', 0);
    }

    public function test_a_guest_who_may_not_download_still_gets_the_old_answer(): void
    {
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);

        $this->get($this->downloadUrlOf($this->photo))->assertForbidden()->assertSessionMissing('guest_email_required');
        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden()->assertJsonMissingPath('error');
    }

    public function test_the_download_mode_is_not_offered_until_the_gallery_can_ask_the_guest_for_an_address(): void
    {
        config(['ftdsk.favorites.download_ask_offered' => false]);
        // Svečio lange adreso įvesti dar nėra kur: įjungus režimą, galerija niekam neatiduotų nė vieno failo.
        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Action])->save();

        $this->asDevice($this->ownerDevice)->post(route('app.albums.guests.ask', ['album' => $this->album->id]), ['ask' => 'download'])
            ->assertSessionHasErrors('ask');
        $this->assertSame(GuestEmailAsk::Action, $this->album->refresh()->guest_email_ask);

        $this->asDevice($this->ownerDevice)->get(route('app.albums.guests', ['album' => $this->album->id]))->assertOk()
            ->assertSee('value="action" checked', false)
            ->assertDontSee(__('guests.ask.download'));
    }

    public function test_the_photographer_chooses_the_download_mode(): void
    {
        config(['ftdsk.favorites.download_ask_offered' => true]);
        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Action])->save();

        $this->asDevice($this->ownerDevice)->post(route('app.albums.guests.ask', ['album' => $this->album->id]), ['ask' => 'download'])
            ->assertSessionHasNoErrors();
        $this->assertSame(GuestEmailAsk::Download, $this->album->refresh()->guest_email_ask);

        $this->asDevice($this->ownerDevice)->get(route('app.albums.guests', ['album' => $this->album->id]))->assertOk()
            ->assertSee(__('guests.ask.download'))
            ->assertSee('value="download" checked', false);
    }

    private function identify(): void
    {
        $this->postJson(route('gallery.favorites.guest', $this->address()), ['email' => 'ona@example.test'])->assertOk();
    }

    private function assertNothingTaken(): void
    {
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
        $this->assertDatabaseCount('guest_downloads', 0);
    }

    private function withWebSize(Photo $photo): void
    {
        $preview = new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = 'web';
        $preview->key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(md5('web'), 0, 16), 'jpg');
        $preview->bytes = 12;
        $preview->save();
    }

    /**
     * @param  array<string, string>  $more
     * @return array<string, string>
     */
    private function address(array $more = []): array
    {
        return ['photographer' => 'jonas', 'gallery' => $this->album->slug] + $more;
    }
}
