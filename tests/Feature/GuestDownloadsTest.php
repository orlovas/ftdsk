<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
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
 * D-282: fotografas mato, ką atsisiuntė prisistatęs svečias. Neprisistatęs neįrašomas, o atsisiuntimas veikia kaip veikęs.
 */
class GuestDownloadsTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->uploaded('IMG_1.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_an_original_is_recorded_once_however_often_it_is_taken(): void
    {
        $this->identify();

        $this->get($this->downloadUrlOf($this->photo))->assertRedirect();
        $this->get($this->downloadUrlOf($this->photo))->assertRedirect();

        $record = GuestDownload::query()->sole();
        $this->assertSame(['photo', $this->photo->id, null], [$record->kind, $record->photo_id, $record->raw_file_id]);
        $this->assertNotNull($record->created_at);
    }

    public function test_an_unnamed_guest_downloads_as_before_and_leaves_no_record(): void
    {
        $this->get($this->downloadUrlOf($this->photo))->assertRedirect();

        $this->assertDatabaseCount('guest_downloads', 0);
    }

    public function test_a_refused_download_is_not_recorded(): void
    {
        $this->identify();
        $this->album->forceFill(['access_mode' => AccessMode::Temporary, 'temp_password_hash' => Hash::make('laikinas'), 'temp_password_expires_at' => now()->addDay()])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);

        $this->get($this->downloadUrlOf($this->photo))->assertForbidden();

        $this->assertDatabaseCount('guest_downloads', 0);
    }

    public function test_the_web_size_and_the_zip_are_recorded(): void
    {
        $preview = new Preview;
        $preview->photo_id = $this->photo->id;
        $preview->variant = 'web';
        $preview->key = Photo::previewKey($this->album->id, $this->photo->id, 'web', substr(md5('web'), 0, 16), 'jpg');
        $preview->bytes = 12;
        $preview->save();
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
        // Albumas turi ir web dydį, todėl dalių dvi: imama originalų.
        $part = app(ZipReconciler::class)->reconcile($this->album)->firstOrFail(fn (ZipPart $part): bool => $part->variant === ZipVariant::Original);
        app(ZipPartBuilder::class)->build($part);
        $this->identify();

        $this->get(route('gallery.photo.web', $this->address(['photo' => $this->photo->id])))->assertRedirect();
        $this->get(route('gallery.zip.download', $this->address(['part' => $part->id])))->assertRedirect();

        $this->assertEqualsCanonicalizing(
            [['web', $this->photo->id], ['zip', null]],
            GuestDownload::query()->get()->map(fn (GuestDownload $record): array => [$record->kind, $record->photo_id])->all(),
        );
    }

    public function test_a_raw_file_is_recorded(): void
    {
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        // RAW svečiams – tik galerijoje su slaptažodžiu.
        $this->album->forceFill(['raw_for_guests' => true, 'access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $raws = app(RawTransitions::class);
        $raw = $raws->startUpload($this->album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($raw->original_key, 500);
        // Svečiui duodamas tik patikrintas failas (su SHA-256).
        $raws->markVerified($raws->confirmUpload($raw), str_repeat('a', 64));
        $this->identify();

        $this->getJson(route('gallery.raw.download', $this->address(['raw' => $raw->id])))->assertOk();

        $this->assertSame(['raw', $raw->id], [GuestDownload::query()->sole()->kind, GuestDownload::query()->sole()->raw_file_id]);
    }

    public function test_the_photographer_sees_what_the_guest_took(): void
    {
        $this->identify();
        $this->get($this->downloadUrlOf($this->photo));

        $this->asDevice($this->ownerDevice)->get(route('app.albums.guests', ['album' => $this->album->id]))->assertOk()
            ->assertSee(__('guests.downloaded.photo', ['count' => 1]))
            ->assertSee('IMG_1.jpg')
            ->assertDontSee(__('guests.downloaded.zip'));
    }

    public function test_the_photographer_reads_the_sizes_by_their_purpose(): void
    {
        $this->identify();
        foreach (['photo', 'web'] as $kind) {
            Guest::query()->sole()->downloads()->create(['kind' => $kind, 'photo_id' => $this->photo->id]);
        }

        $this->asDevice($this->ownerDevice)->get(route('app.albums.guests', ['album' => $this->album->id]))->assertOk()
            ->assertSee('Atsisiųsta spausdinimui: 1')
            ->assertSee('Atsisiųsta telefonui ir socialiniams tinklams: 1');
    }

    private function identify(): void
    {
        $this->postJson(route('gallery.favorites.guest', $this->address()), ['email' => 'ona@example.test'])->assertOk();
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
