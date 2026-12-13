<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Jobs\ArchiveOriginal;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\RawTransitions;
use App\Storage\ArchiveStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeArchiveStore;
use Tests\TestCase;

/**
 * RAW priėmimas (D-352, D-353): tik ftdsk+, atskira kvota, naršyklė kelia tiesiai į saugyklą, viena kopija.
 */
class RawUploadTest extends TestCase
{
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    private string $device;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn(Plan::Plus);
        $this->album = $this->createAlbum($this->device);
    }

    public function test_a_free_account_cannot_upload_raw(): void
    {
        $device = $this->signIn(Plan::Free);
        $album = $this->createAlbum($device);
        $files = ['files' => [['name' => 'IMG_1.CR3', 'size' => 100]]];

        $this->asDevice($device)->postJson(route('app.albums.raw.plan', $album), $files)->assertForbidden();
        $this->asDevice($device)->postJson(route('app.albums.raw.open', $album), $files)->assertForbidden();

        $this->assertSame(0, RawFile::query()->count());
        $this->assertSame([], $this->originals->uploadSizes);
    }

    public function test_opening_creates_a_row_and_signs_exactly_the_declared_size(): void
    {
        $response = $this->openRaw([['name' => 'Ceremonija/IMG_1.CR3', 'size' => 90 * self::MB]])->assertOk();

        $raw = RawFile::query()->sole();
        $key = 'r/'.$this->album->account_id.'/'.$this->album->id.'/'.$raw->id;

        $this->assertSame($key, $raw->original_key);
        $this->assertSame('Ceremonija/IMG_1.CR3', $raw->original_name);
        $this->assertNull($raw->uploaded_at);
        $this->assertSame([$key => 90 * self::MB], $this->originals->uploadSizes);
        $response->assertJsonPath('files.0.status', 'upload')->assertJsonPath('files.0.raw', $raw->id);
        $this->assertNotEmpty($response->json('files.0.url'));
    }

    public function test_only_raw_and_xmp_of_an_allowed_size_are_taken(): void
    {
        $response = $this->openRaw([
            ['name' => 'a.jpg', 'size' => 100],
            ['name' => 'b.cr3', 'size' => 200 * self::MB + 1],
            ['name' => 'c.NEF', 'size' => 200 * self::MB],
            ['name' => 'd.xmp', 'size' => self::MB + 1],
            ['name' => 'e.xmp', 'size' => self::MB],
            ['name' => 'f.arw', 'size' => 0],
        ])->assertOk();

        $this->assertSame(
            ['type', 'size', null, 'size', null, 'empty'],
            array_map(fn (array $file) => $file['reason'] ?? null, $response->json('files')),
        );
        $this->assertEqualsCanonicalizing(['c.NEF', 'e.xmp'], RawFile::query()->pluck('original_name')->all());
    }

    public function test_the_raw_quota_stops_the_whole_portion(): void
    {
        $this->accountOf($this->device)->forceFill(['raw_quota_bytes' => 10 * self::MB])->save();
        $files = [['name' => 'a.cr3', 'size' => 6 * self::MB], ['name' => 'b.cr3', 'size' => 5 * self::MB]];

        $plan = $this->asDevice($this->device)->postJson(route('app.albums.raw.plan', $this->album), ['files' => $files])->assertOk();
        $this->assertNotNull($plan->json('quota'));

        $this->openRaw($files)->assertStatus(422);

        $this->assertSame(0, RawFile::query()->count());
        $this->assertSame([], $this->originals->uploadSizes);
    }

    public function test_the_plan_changes_nothing(): void
    {
        $this->asDevice($this->device)
            ->postJson(route('app.albums.raw.plan', $this->album), ['files' => [['name' => 'a.cr3', 'size' => 100]]])
            ->assertOk()
            ->assertJsonPath('files.0.status', 'upload')
            ->assertJsonPath('quota', null);

        $this->assertSame(0, RawFile::query()->count());
        $this->assertSame([], $this->originals->uploadSizes);
    }

    public function test_confirming_checks_the_object_in_the_store(): void
    {
        $raw = $this->opened('a.cr3', 500);

        $this->confirm($raw)->assertOk()->assertJsonPath('status', 'uploading');

        $this->originals->put($raw->original_key, 500);
        $this->confirm($raw)->assertOk()->assertJsonPath('status', 'ready');

        $raw->refresh();
        $this->assertSame(500, $raw->bytes);
        $this->assertNotNull($raw->uploaded_at);
        $this->assertNull($raw->deleted_at);
    }

    public function test_an_object_of_another_size_is_refused(): void
    {
        $raw = $this->opened('a.cr3', 500);
        $this->originals->put($raw->original_key, 501);

        $this->confirm($raw)->assertOk()->assertJsonPath('status', 'rejected');

        $raw->refresh();
        $this->assertNull($raw->uploaded_at);
        $this->assertNotNull($raw->deleted_at);
    }

    public function test_an_unavailable_store_leaves_the_file_as_it_was(): void
    {
        $raw = $this->opened('a.cr3', 500);
        $this->originals->down = true;

        $this->confirm($raw)->assertStatus(503);

        $this->assertNull($raw->refresh()->deleted_at);
        $this->assertNull($raw->uploaded_at);
    }

    public function test_nobody_reaches_another_photographers_album_or_file(): void
    {
        $other = $this->signIn(Plan::Plus);
        $otherAlbum = $this->createAlbum($other);
        $raw = $this->opened('a.cr3', 500);
        $files = ['files' => [['name' => 'b.cr3', 'size' => 1]]];

        $this->asDevice($other)->postJson(route('app.albums.raw.plan', $this->album), $files)->assertNotFound();
        $this->asDevice($other)->postJson(route('app.albums.raw.open', $this->album), $files)->assertNotFound();
        $this->asDevice($other)->postJson(route('app.albums.raw.uploaded', [$this->album, $raw]))->assertNotFound();
        $this->asDevice($other)->postJson(route('app.albums.raw.uploaded', [$otherAlbum, $raw]))->assertNotFound();
    }

    public function test_the_same_name_and_size_is_already_there_or_is_resumed(): void
    {
        $raw = $this->opened('100CANON/IMG_1.CR3', 500);

        // Nebaigtas: ta pati eilutė, nauja nuoroda.
        $this->openRaw([['name' => '100CANON/IMG_1.CR3', 'size' => 500]])->assertJsonPath('files.0.raw', $raw->id);
        $this->assertSame(1, RawFile::query()->count());

        $this->originals->put($raw->original_key, 500);
        $this->confirm($raw);

        $this->openRaw([['name' => '100CANON/IMG_1.CR3', 'size' => 500]])->assertJsonPath('files.0.status', 'done');
        $this->assertSame(1, RawFile::query()->count());
    }

    public function test_the_same_name_with_another_size_is_numbered(): void
    {
        $this->opened('100CANON/IMG_1.CR3', 500);

        $this->openRaw([['name' => '100CANON/IMG_1.CR3', 'size' => 600]])
            ->assertJsonPath('files.0.status', 'upload')
            ->assertJsonPath('files.0.stored_as', '100CANON/IMG_1 [2].CR3');
        // Tą patį aplanką pasirinkus iš naujo, „[2]“ atpažįstamas pagal dydį, o ne kuriamas „[3]“.
        $this->openRaw([['name' => '100CANON/IMG_1.CR3', 'size' => 600]])
            ->assertJsonPath('files.0.stored_as', '100CANON/IMG_1 [2].CR3');
        // Didžiosios ir mažosios raidės nesiskiria.
        $this->openRaw([['name' => '100canon/img_1.cr3', 'size' => 700]])
            ->assertJsonPath('files.0.stored_as', '100canon/img_1 [3].cr3');

        $this->assertSame(3, RawFile::query()->count());
    }

    public function test_a_file_the_system_numbered_itself_is_not_taken_for_the_original(): void
    {
        // Windows kopijas vadina „IMG (2).CR3“, o nesuspaustų RAW dydžiai vienodi: originalas turi būti įkeltas.
        $copy = $this->opened('IMG (2).CR3', 500);
        $this->originals->put($copy->original_key, 500);
        $this->confirm($copy);

        $this->openRaw([['name' => 'IMG.CR3', 'size' => 500]])
            ->assertJsonPath('files.0.status', 'upload')
            ->assertJsonMissingPath('files.0.stored_as');

        $this->assertSame(2, RawFile::query()->count());
    }

    public function test_two_files_of_one_portion_never_share_an_object(): void
    {
        $this->opened('IMG (2).CR3', 500);

        $response = $this->openRaw([['name' => 'IMG.CR3', 'size' => 500], ['name' => 'IMG (2).CR3', 'size' => 500]]);

        $this->assertNotSame($response->json('files.0.raw'), $response->json('files.1.raw'));
        $this->assertSame(2, RawFile::query()->count());
    }

    public function test_a_started_file_is_resumed_rather_than_taken_for_a_numbered_one(): void
    {
        $this->opened('IMG.CR3', 400);
        $numbered = $this->opened('IMG.CR3', 500);
        $this->originals->put($numbered->original_key, 500);
        $this->confirm($numbered);
        $started = $this->opened('IMG.CR3', 600);

        $this->openRaw([['name' => 'IMG.CR3', 'size' => 600]])->assertJsonPath('files.0.raw', $started->id);
    }

    public function test_an_xmp_follows_the_number_of_its_raw(): void
    {
        $this->opened('IMG.CR3', 400);

        $response = $this->openRaw([['name' => 'IMG.xmp', 'size' => 10], ['name' => 'IMG.CR3', 'size' => 500]]);

        $response->assertJsonPath('files.0.stored_as', 'IMG [2].xmp')->assertJsonPath('files.1.stored_as', 'IMG [2].CR3');
        $this->openRaw([['name' => 'IMG.xmp', 'size' => 10], ['name' => 'IMG.CR3', 'size' => 500]])
            ->assertJsonPath('files.0.stored_as', 'IMG [2].xmp');
        $this->assertSame(3, RawFile::query()->count());
    }

    public function test_a_late_xmp_sent_with_its_uploaded_raw_gets_the_same_number(): void
    {
        $this->opened('IMG.CR3', 400);
        $raw = $this->opened('IMG.CR3', 500);
        $this->originals->put($raw->original_key, 500);
        $this->confirm($raw);

        // Naršyklė siunčia visą kadrą, nors RAW jau priimtas: tik tada serveris žino jo numerį.
        $this->openRaw([['name' => 'IMG.CR3', 'size' => 500], ['name' => 'IMG.xmp', 'size' => 10]])
            ->assertJsonPath('files.0.status', 'done')->assertJsonPath('files.1.stored_as', 'IMG [2].xmp');
    }

    public function test_a_name_too_long_to_number_is_refused_alone(): void
    {
        $this->openRaw([['name' => str_repeat('a', 500).'.cr3', 'size' => 5], ['name' => 'b.cr3', 'size' => 5]])
            ->assertOk()
            ->assertJsonPath('files.0.reason', 'name')
            ->assertJsonPath('files.1.status', 'upload');
    }

    public function test_a_trashed_album_takes_nothing(): void
    {
        $this->album->forceFill(['trashed_at' => now()])->save();

        $this->openRaw([['name' => 'a.cr3', 'size' => 1]])->assertNotFound();
    }

    public function test_raw_is_never_copied_to_the_second_store_and_the_gallery_does_not_see_it(): void
    {
        config(['ftdsk.archive.copy.enabled' => true]);
        $archive = new FakeArchiveStore;
        $this->app->instance(ArchiveStore::class, $archive);

        $raw = $this->opened('a.cr3', 500);
        $this->originals->put($raw->original_key, 500);
        $this->confirm($raw);
        $this->travel(3)->hours();

        $this->artisan('ftdsk:archive-originals')->assertSuccessful();
        $this->artisan('ftdsk:check-second-copy')->assertSuccessful();

        Queue::assertNotPushed(ArchiveOriginal::class);
        $this->assertSame(0, $archive->puts);
        $this->assertSame(0, $this->album->photos()->count());
        $this->assertSame(0, $this->accountOf($this->device)->bytes_originals);
    }

    public function test_a_file_reported_as_stored_comes_with_its_checksum_once_it_is_known(): void
    {
        $raw = $this->opened('IMG_1.CR3', 100);
        $this->originals->put($raw->original_key, 100);
        $this->asDevice($this->device)->postJson(route('app.albums.raw.uploaded', ['album' => $this->album->id, 'raw' => $raw->id]))->assertOk();
        $files = ['files' => [['name' => 'IMG_1.CR3', 'size' => 100]]];

        foreach (['app.albums.raw.plan', 'app.albums.raw.open'] as $route) {
            $this->asDevice($this->device)->postJson(route($route, $this->album), $files)
                ->assertOk()->assertJsonPath('files.0.status', 'done')->assertJsonMissingPath('files.0.sha256');
        }

        $sha256 = str_repeat('ab', 32);
        app(RawTransitions::class)->markVerified($raw->refresh(), $sha256);

        foreach (['app.albums.raw.plan', 'app.albums.raw.open'] as $route) {
            $this->asDevice($this->device)->postJson(route($route, $this->album), $files)
                ->assertOk()->assertJsonPath('files.0.status', 'done')->assertJsonPath('files.0.sha256', $sha256);
        }
    }

    private function createAlbum(string $device): Album
    {
        $id = $this->asDevice($device)->postJson(route('app.albums.store'), ['title' => 'RAW'])->assertCreated()->json('id');

        return Album::query()->findOrFail($id);
    }

    /**
     * @param  list<array{name: string, size: int}>  $files
     * @return TestResponse<Response>
     */
    private function openRaw(array $files): TestResponse
    {
        return $this->asDevice($this->device)->postJson(route('app.albums.raw.open', $this->album), ['files' => $files]);
    }

    private function opened(string $name, int $size): RawFile
    {
        return RawFile::query()->findOrFail($this->openRaw([['name' => $name, 'size' => $size]])->assertOk()->json('files.0.raw'));
    }

    /**
     * @return TestResponse<Response>
     */
    private function confirm(RawFile $raw): TestResponse
    {
        return $this->asDevice($this->device)->postJson(route('app.albums.raw.uploaded', [$this->album, $raw]));
    }
}
