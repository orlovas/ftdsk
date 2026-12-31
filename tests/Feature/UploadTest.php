<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Number;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * B-02, PR 2 „Įkėlimas“: serverio dalis. Naršyklės dalis tikrinama tests/browser.
 */
class UploadTest extends TestCase
{
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    /** Albumo adreso dalis: pavadinimas ir 6 atsitiktiniai ženklai be balsių (D-138). */
    private const ALBUM_TAIL = '/^[a-z0-9-]+-[bcdfghjkmnpqrstvwxz2-9]{6}$/';

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
    }

    // ------------------------------------------------------------ albumas

    public function test_dropping_a_folder_creates_a_draft_album_named_after_it(): void
    {
        $response = $this->asDevice($this->device)
            ->postJson(route('app.albums.store'), ['title' => 'Ieva ir Tomas'])
            ->assertCreated();

        $album = Album::query()->sole();

        $this->assertSame('Ieva ir Tomas', $album->title);
        $this->assertMatchesRegularExpression(self::ALBUM_TAIL, $album->slug, 'ieva-ir-tomas');
        $this->assertStringStartsWith('ieva-ir-tomas-', $album->slug);
        $this->assertSame(AccessMode::Open, $album->access_mode);
        $this->assertNull($album->published_at);
        $this->assertSame($this->accountOf($this->device)->id, $album->account_id);
        $response->assertJson(['id' => $album->id, 'url' => route('app.albums.show', ['album' => $album->id])]);
    }

    public function test_albums_with_the_same_title_get_different_addresses(): void
    {
        $first = $this->createAlbum('Export');
        $second = $this->createAlbum('Export');
        $third = $this->createAlbum('Export');

        $slugs = [$first->slug, $second->slug, $third->slug];

        $this->assertCount(3, array_unique($slugs));

        foreach ($slugs as $slug) {
            $this->assertMatchesRegularExpression('/^export-[bcdfghjkmnpqrstvwxz2-9]{6}$/', $slug);
        }
    }

    public function test_a_taken_tail_is_never_reused_for_the_same_title(): void
    {
        // Abėcėlėje dvi raidės, uodega viena: laisvų adresų tik du, todėl antras albumas privalo rasti likusį.
        config(['ftdsk.albums.slug_suffix_alphabet' => 'bc', 'ftdsk.albums.slug_suffix_length' => 1]);

        $slugs = [$this->createAlbum('Export')->slug, $this->createAlbum('Export')->slug];

        $this->assertEqualsCanonicalizing(['export-b', 'export-c'], $slugs);
    }

    public function test_it_gives_up_instead_of_looping_forever_when_no_free_address_exists(): void
    {
        // Viena raidė ir vienas simbolis: laisvas tik 'export-b'. Antras albumas turi sustoti, o ne sukti ciklą.
        config(['ftdsk.albums.slug_suffix_alphabet' => 'b', 'ftdsk.albums.slug_suffix_length' => 1]);

        $this->assertSame('export-b', $this->createAlbum('Export')->slug);

        $this->expectException(RuntimeException::class);

        // Per servisą, ne per užklausą: HTTP sluoksnis išimtį paverstų atsakymu 500.
        app(AlbumCreator::class)->createDraft($this->accountOf($this->device), 'Export');
    }

    public function test_lithuanian_letters_in_the_title_become_plain_ones_in_the_address(): void
    {
        $this->assertStringStartsWith('vestuves-zalgiris-', $this->createAlbum('Vestuvės: Žalgiris!')->slug);
    }

    public function test_a_title_without_letters_or_digits_still_gets_an_address(): void
    {
        $this->assertMatchesRegularExpression('/^albumas-[bcdfghjkmnpqrstvwxz2-9]{6}$/', $this->createAlbum('???')->slug);
    }

    public function test_an_album_without_a_folder_name_gets_a_dated_title(): void
    {
        $this->travelTo('2026-11-15 12:00:00');

        $album = $this->createAlbum('');

        $this->assertSame(__('ftdsk.albums.untitled', ['date' => '2026-11-15']), $album->title);
    }

    public function test_an_album_of_another_account_looks_like_it_does_not_exist(): void
    {
        $album = $this->createAlbum('Mano');
        $stranger = $this->signIn();

        $this->asDevice($stranger)->get(route('app.albums.show', ['album' => $album->id]))->assertNotFound();
        $this->asDevice($stranger)
            ->postJson(route('app.albums.uploads.open', ['album' => $album->id]), ['files' => [$this->file('a.jpg')]])
            ->assertNotFound();

        $this->assertSame(0, Photo::query()->count());
    }

    public function test_upload_routes_require_a_connected_device(): void
    {
        $album = $this->createAlbum('Mano');

        $this->asNewBrowser()->get(route('app.albums.create'))->assertUnauthorized();
        $this->asNewBrowser()
            ->postJson(route('app.albums.uploads.open', ['album' => $album->id]), ['files' => [$this->file('a.jpg')]])
            ->assertUnauthorized();
    }

    // ------------------------------------------------------------ nuorodos

    public function test_opening_a_batch_creates_uploading_photos_and_returns_signed_urls(): void
    {
        $this->travelTo('2026-11-15 12:00:00');
        $album = $this->createAlbum('Vestuvės');

        $response = $this->open($album, [$this->file('IMG_0001.jpg', 5 * self::MB), $this->file('sub/IMG_0002.HEIC', 3 * self::MB)])
            ->assertOk();

        $photos = Photo::query()->orderBy('original_name')->get();

        $this->assertCount(2, $photos);

        foreach ($photos as $index => $photo) {
            $this->assertSame(PhotoStatus::Uploading, $photo->status);
            $this->assertSame('o/'.$album->account_id.'/'.$album->id.'/'.$photo->id, $photo->original_key);
            $this->assertStringNotContainsString('IMG', $photo->original_key);
            $this->assertTrue($photo->upload_expires_at->equalTo(now()->addMinutes(60)));

            $response->assertJsonPath("files.$index.status", 'upload');
            $response->assertJsonPath("files.$index.photo", $photo->id);
            // Nuoroda pasirašoma būtent su užsakytu dydžiu (IMG_0001.jpg – 5 MB, IMG_0002.HEIC – 3 MB). Tikrinama prieš
            // kitą eilutę, kuri pati kviečia uploadUrl() ir perrašytų UploadIntake įrašytą dydį.
            $this->assertSame([5 * self::MB, 3 * self::MB][$index], $this->originals->uploadSizes[$photo->original_key]);
            $response->assertJsonPath("files.$index.url", $this->originals->uploadUrl($photo->original_key, $photo->bytes_declared, now()->addMinutes(60)));
        }
    }

    public function test_a_batch_is_limited_to_fifty_files(): void
    {
        $album = $this->createAlbum('Vestuvės');

        $this->open($album, $this->files(51))->assertUnprocessable();
        $this->assertSame(0, Photo::query()->count());

        $this->open($album, $this->files(50))->assertOk();
        $this->assertSame(50, Photo::query()->count());
    }

    public function test_a_30_mb_file_and_an_mp4_are_refused_before_upload(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $files = [
            $this->file('big.jpg', 30 * self::MB),
            $this->file('video.mp4', self::MB),
            $this->file('empty.jpg', 0),
            $this->file('ok.tiff', 25 * self::MB),
        ];

        $this->plan($album, $files)
            ->assertOk()
            ->assertJsonPath('files.0', ['name' => 'big.jpg', 'status' => 'rejected', 'reason' => 'size'])
            ->assertJsonPath('files.1', ['name' => 'video.mp4', 'status' => 'rejected', 'reason' => 'type'])
            ->assertJsonPath('files.2', ['name' => 'empty.jpg', 'status' => 'rejected', 'reason' => 'empty'])
            ->assertJsonPath('files.3', ['name' => 'ok.tiff', 'status' => 'upload']);

        $this->open($album, $files)->assertOk()->assertJsonMissingPath('files.0.url')->assertJsonMissingPath('files.1.url');

        $this->assertSame(['ok.tiff'], Photo::query()->pluck('original_name')->all());
    }

    public function test_malformed_file_lists_are_refused(): void
    {
        $album = $this->createAlbum('Vestuvės');

        foreach ([
            [],
            'not a list',
            [['name' => 'a.jpg']],
            [['name' => '', 'size' => 1]],
            [['name' => 'a.jpg', 'size' => '100']],
            [['name' => 'a.jpg', 'size' => -1]],
            [['name' => "a\n.jpg", 'size' => 1]],
            [$this->file('a.jpg'), $this->file('a.jpg')],
        ] as $files) {
            $this->asDevice($this->device)
                ->postJson(route('app.albums.uploads.open', ['album' => $album->id]), ['files' => $files])
                ->assertUnprocessable();
        }

        $this->assertSame(0, Photo::query()->count());
    }

    // ------------------------------------------------------------ patvirtinimas (D-027)

    public function test_a_confirmed_upload_moves_to_processing_after_the_object_is_checked(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $photo = $this->openOne($album, 'IMG_0001.jpg', 5 * self::MB);
        $this->originals->put($photo->original_key, 5 * self::MB);

        $this->confirm($album, $photo)
            ->assertOk()
            ->assertJson([
                'status' => 'processing',
                'stored' => true,
                'progress' => ['stored' => 1, 'stored_bytes' => 5 * self::MB, 'uploading' => 0, 'failed' => []],
            ]);

        $photo->refresh();

        $this->assertSame(PhotoStatus::Processing, $photo->status);
        $this->assertSame(5 * self::MB, $photo->bytes);
        $this->assertSame(1, $photo->uploaded_seq);
        $this->assertSame(5 * self::MB, $this->accountOf($this->device)->bytes_originals);
    }

    public function test_a_missing_object_marks_the_photo_failed(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $photo = $this->openOne($album, 'IMG_0001.jpg', self::MB);

        $this->confirm($album, $photo)->assertOk()->assertJson(['status' => 'failed', 'stored' => false]);

        $this->assertSame(PhotoStatus::Failed, $photo->refresh()->status);
        $this->assertSame(0, $this->accountOf($this->device)->bytes_originals);
    }

    public function test_an_object_of_another_size_marks_the_photo_failed_and_stays_in_the_store(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $photo = $this->openOne($album, 'IMG_0001.jpg', self::MB);
        $this->originals->put($photo->original_key, self::MB - 1);

        $this->confirm($album, $photo)
            ->assertOk()
            ->assertJson(['status' => 'failed', 'progress' => ['stored' => 0, 'failed' => ['IMG_0001.jpg']]]);

        $this->assertSame(PhotoStatus::Failed, $photo->refresh()->status);
        $this->assertNull($photo->bytes);
        // 2 invariantas: programa objekto netrina.
        $this->assertSame([$photo->original_key => self::MB - 1], $this->originals->objects);
    }

    public function test_an_object_larger_than_the_limit_marks_the_photo_failed(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $photo = $this->openOne($album, 'IMG_0001.jpg', 20 * self::MB);
        $this->originals->put($photo->original_key, 20 * self::MB);

        config(['ftdsk.upload.max_file_bytes' => 10 * self::MB]);

        $this->confirm($album, $photo)->assertOk()->assertJson(['status' => 'failed']);
    }

    public function test_confirming_twice_changes_nothing(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $photo = $this->openOne($album, 'IMG_0001.jpg', self::MB);
        $this->originals->put($photo->original_key, self::MB);

        $this->confirm($album, $photo)->assertOk();
        $this->confirm($album, $photo)->assertOk()->assertJson(['status' => 'processing', 'progress' => ['stored' => 1]]);

        $this->assertSame(self::MB, $this->accountOf($this->device)->bytes_originals);
        $this->assertSame(1, $photo->refresh()->uploaded_seq);
    }

    public function test_when_the_store_does_not_answer_the_photo_stays_uploading(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $photo = $this->openOne($album, 'IMG_0001.jpg', self::MB);
        $this->originals->put($photo->original_key, self::MB);
        $this->originals->down = true;

        $this->confirm($album, $photo)->assertStatus(Response::HTTP_SERVICE_UNAVAILABLE);
        $this->assertSame(PhotoStatus::Uploading, $photo->refresh()->status);

        $this->originals->down = false;

        $this->confirm($album, $photo)->assertOk()->assertJson(['status' => 'processing']);
    }

    public function test_a_photo_cannot_be_confirmed_through_another_album(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $other = $this->createAlbum('Krikštynos');
        $photo = $this->openOne($album, 'IMG_0001.jpg', self::MB);
        $this->originals->put($photo->original_key, self::MB);

        $this->confirm($other, $photo)->assertNotFound();
        $this->assertSame(PhotoStatus::Uploading, $photo->refresh()->status);
    }

    public function test_photos_are_numbered_in_the_order_they_were_uploaded(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $first = $this->openOne($album, 'b.jpg', self::MB);
        $second = $this->openOne($album, 'a.jpg', self::MB);

        $this->store($album, $second);
        $this->store($album, $first);

        $this->assertSame(1, $second->refresh()->uploaded_seq);
        $this->assertSame(2, $first->refresh()->uploaded_seq);
    }

    // ------------------------------------------------------------ pakartotinis nutempimas (D-075, D-128)

    public function test_dropping_the_same_folder_again_uploads_nothing(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $files = $this->files(453, 5 * self::MB);

        foreach (array_chunk($files, 50) as $batch) {
            $this->open($album, $batch)->assertOk();
        }

        Photo::query()->get()->each(fn (Photo $photo) => $this->store($album, $photo));

        $this->assertSame(453, Photo::query()->where('status', PhotoStatus::Processing)->count());

        $plan = $this->plan($album, $files)->assertOk()->assertJsonPath('quota', null);

        $this->assertSame(['done'], array_values(array_unique(array_column($plan->json('files'), 'status'))));

        $this->open($album, array_slice($files, 0, 50))->assertOk()->assertJsonMissingPath('files.0.url');

        $this->assertSame(453, Photo::query()->count());
    }

    public function test_a_changed_file_replaces_the_one_with_the_same_name(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $old = $this->openOne($album, 'IMG_0001.jpg', 5 * self::MB);
        $this->store($album, $old);

        $this->plan($album, [$this->file('IMG_0001.jpg', 6 * self::MB)])->assertJsonPath('files.0.status', 'upload');

        $new = $this->openOne($album, 'IMG_0001.jpg', 6 * self::MB);

        // Kol naujas failas nepriimtas, galioja senasis.
        $this->assertNull($old->refresh()->deleted_at);

        $this->store($album, $new)->assertJson(['progress' => ['stored' => 1, 'stored_bytes' => 6 * self::MB]]);

        $this->assertNotNull($old->refresh()->deleted_at);
        $this->assertSame(PhotoStatus::Processing, $old->status);
        $this->assertNotSame($old->original_key, $new->original_key);
        $this->assertSame(6 * self::MB, $this->accountOf($this->device)->bytes_originals);
        // Senojo failo objektas lieka saugykloje (2 invariantas).
        $this->assertArrayHasKey($old->original_key, $this->originals->objects);
    }

    public function test_a_name_taken_by_another_file_offers_a_free_numbered_name(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $this->store($album, $this->openOne($album, 'A/IMG.jpg', 5 * self::MB));
        $this->store($album, $this->openOne($album, 'A/img (2).JPG', 4 * self::MB));

        // „(2)“ užimtas (didžiosios raidės nesvarbios), „(3)“ – toje pačioje nutemptoje porcijoje.
        $this->plan($album, [$this->file('A/IMG.jpg', 6 * self::MB), $this->file('A/IMG (3).jpg', self::MB), $this->file('A/new.jpg', self::MB)])
            ->assertJsonPath('files.0.status', 'upload')
            ->assertJsonPath('files.0.keep_as', 'A/IMG (4).jpg')
            ->assertJsonMissingPath('files.1.keep_as')
            ->assertJsonMissingPath('files.2.keep_as');
    }

    public function test_keeping_both_leaves_the_old_file_and_is_recognised_when_dropped_again(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $old = $this->openOne($album, 'IMG.jpg', 5 * self::MB);
        $this->store($album, $old);

        $this->plan($album, [$this->file('IMG.jpg', 6 * self::MB)])->assertJsonPath('files.0.keep_as', 'IMG (2).jpg');
        $second = $this->openOne($album, 'IMG (2).jpg', 6 * self::MB);

        // Įkėlimas nutrūko: neklausiama iš naujo, tęsiama tuo pačiu vardu ir ta pačia eilute.
        $this->plan($album, [$this->file('IMG.jpg', 6 * self::MB)])
            ->assertJsonPath('files.0.status', 'upload')
            ->assertJsonPath('files.0.upload_as', 'IMG (2).jpg')
            ->assertJsonMissingPath('files.0.keep_as');

        $this->store($album, $second)->assertJson(['progress' => ['stored' => 2]]);

        $this->assertNull($old->refresh()->deleted_at);
        $this->plan($album, [$this->file('IMG.jpg', 6 * self::MB)])->assertJsonPath('files.0.status', 'done');
        $this->plan($album, [$this->file('IMG.jpg', 5 * self::MB)])->assertJsonPath('files.0.status', 'done');
        $this->plan($album, [$this->file('IMG.jpg', 7 * self::MB)])->assertJsonPath('files.0.keep_as', 'IMG (3).jpg');
    }

    public function test_a_kept_copy_is_recognised_even_when_an_earlier_number_is_free_again(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $this->store($album, $this->openOne($album, 'IMG.jpg', 5 * self::MB));
        $second = $this->openOne($album, 'IMG (2).jpg', 6 * self::MB);
        $this->store($album, $second);
        $this->store($album, $this->openOne($album, 'IMG (3).jpg', 7 * self::MB));
        $second->refresh()->forceFill(['deleted_at' => now()])->save();

        $this->plan($album, [$this->file('IMG.jpg', 7 * self::MB)])->assertJsonPath('files.0.status', 'done');
        $this->plan($album, [$this->file('IMG.jpg', 8 * self::MB)])->assertJsonPath('files.0.keep_as', 'IMG (2).jpg');
    }

    public function test_an_interrupted_file_is_resumed_in_the_same_photo_row(): void
    {
        $this->travelTo('2026-11-15 12:00:00');
        $album = $this->createAlbum('Vestuvės');
        $photo = $this->openOne($album, 'IMG_0001.jpg', self::MB);

        $this->travel(50)->minutes();

        $again = $this->open($album, [$this->file('IMG_0001.jpg', self::MB)])->assertOk();

        $again->assertJsonPath('files.0.photo', $photo->id);
        $this->assertSame(1, Photo::query()->count());
        $this->assertTrue($photo->refresh()->upload_expires_at->equalTo(now()->addMinutes(60)));
    }

    public function test_a_failed_file_can_be_uploaded_again_and_the_failed_row_is_retired(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $failed = $this->openOne($album, 'IMG_0001.jpg', self::MB);
        $this->confirm($album, $failed)->assertJson(['status' => 'failed']);

        $retry = $this->openOne($album, 'IMG_0001.jpg', self::MB);

        $this->assertNotSame($failed->id, $retry->id);

        $this->store($album, $retry)->assertJson(['progress' => ['stored' => 1, 'failed' => []]]);

        $this->assertNotNull($failed->refresh()->deleted_at);
    }

    // ------------------------------------------------------------ limitas

    public function test_free_accounts_get_fifteen_gigabytes_and_one_more_of_tolerance(): void
    {
        config(['ftdsk.upload.max_file_bytes' => 20 * 1024 * self::MB]);
        $album = $this->createAlbum('Vestuvės');

        $this->store($album, $this->openOne($album, 'a.jpg', 15 * 1024 * self::MB));

        // 15 GB užimta: dar telpa 1 GB paklaidos, bet ne daugiau.
        $this->plan($album, [$this->file('b.jpg', 1024 * self::MB)])->assertJsonPath('quota', null);
        $this->plan($album, [$this->file('b.jpg', 1024 * self::MB + 1)])
            ->assertOk()
            ->assertJsonPath('quota', fn (?string $message) => is_string($message) && $message !== '');

        $this->open($album, [$this->file('b.jpg', 1024 * self::MB + 1)])
            ->assertUnprocessable()
            ->assertJsonStructure(['quota']);

        $this->assertSame(1, Photo::query()->count());
    }

    public function test_files_still_uploading_count_towards_the_limit(): void
    {
        config(['ftdsk.upload.max_file_bytes' => 20 * 1024 * self::MB]);
        $album = $this->createAlbum('Vestuvės');
        $other = $this->createAlbum('Krikštynos');

        $this->open($album, [$this->file('a.jpg', 10 * 1024 * self::MB)])->assertOk();
        $this->open($other, [$this->file('b.jpg', 7 * 1024 * self::MB)])->assertUnprocessable();
        $this->open($other, [$this->file('b.jpg', 6 * 1024 * self::MB)])->assertOk();

        // Jau pradėtas failas limito antrą kartą neužima.
        $this->open($album, [$this->file('a.jpg', 10 * 1024 * self::MB)])->assertOk();
    }

    public function test_deleted_photos_take_space_until_the_trash_term_ends(): void
    {
        $album = $this->fullAndEmptied();
        $second = $this->openOne($album, 'b.jpg', 15 * 1024 * self::MB);
        $this->store($album, $second);

        // 30 GB užimta (15 šiukšlinėje, 15 galerijoje): paskyros ribos paklaida dar likusi, o vietos kartu su šiukšline – ne.
        $full = Number::fileSize(30 * 1024 * self::MB, precision: 1);
        $message = __('ftdsk.upload.quota_trash', [
            'limit' => $full, 'used' => $full, 'requested' => Number::fileSize(self::MB, precision: 1), 'days' => 14,
        ]);
        $this->open($album, [$this->file('c.jpg', self::MB)])->assertUnprocessable()->assertJsonPath('quota', $message);
        $this->plan($album, [$this->file('c.jpg', self::MB)])->assertOk()->assertJsonPath('quota', $message);

        // Terminas praėjo – vieta laisva, nors fizinis trynimas dar nepaleistas.
        $this->travel(14)->days();
        $this->open($album, [$this->file('c.jpg', self::MB)])->assertOk();
    }

    public function test_restoring_from_a_full_trash_is_not_stopped_by_the_trash_itself(): void
    {
        $album = $this->fullAndEmptied();
        $trashed = Photo::query()->sole();
        $this->store($album, $this->openOne($album, 'b.jpg', 15 * 1024 * self::MB));
        app(PhotoTransitions::class)->delete($album, [Photo::query()->where('original_name', 'b.jpg')->sole()->id]);

        $this->assertSame(1, app(PhotoTransitions::class)->restore($album, [$trashed->id]));
    }

    public function test_an_unusable_file_takes_space_but_a_file_that_never_arrived_does_not(): void
    {
        config(['ftdsk.quota.free_bytes' => 10 * self::MB, 'ftdsk.quota.free_tolerance_bytes' => 0]);
        $album = $this->createAlbum('Vestuvės');
        $transitions = app(PhotoTransitions::class);

        // Neatkeliavęs failas: nuotrauka „failed“ be dydžio.
        $transitions->verifyUpload($this->openOne($album, 'dingo.jpg', 10 * self::MB));

        foreach (['x.jpg', 'y.jpg'] as $name) {
            $photo = $this->openOne($album, $name, 10 * self::MB);
            $this->store($album, $photo);
            $transitions->reject($photo->refresh(), 'signature');
        }

        $this->open($album, [$this->file('z.jpg', 1)])->assertUnprocessable();
    }

    public function test_an_upload_deleted_before_it_was_confirmed_still_takes_space(): void
    {
        config(['ftdsk.quota.free_bytes' => 10 * self::MB, 'ftdsk.quota.free_tolerance_bytes' => 0]);
        $album = $this->createAlbum('Vestuvės');

        // Nuoroda dar galioja, todėl objektas gali atsirasti ir po ištrynimo.
        foreach (['x.jpg', 'y.jpg'] as $name) {
            app(PhotoTransitions::class)->delete($album, [$this->openOne($album, $name, 10 * self::MB)->id]);
        }

        $this->open($album, [$this->file('z.jpg', 1)])->assertUnprocessable();
    }

    public function test_plus_accounts_have_no_limit(): void
    {
        config(['ftdsk.upload.max_file_bytes' => 200 * 1024 * self::MB]);
        $this->device = $this->signIn(Plan::Plus);
        $album = $this->createAlbum('Vestuvės');

        $this->open($album, [$this->file('a.jpg', 100 * 1024 * self::MB)])->assertOk();
    }

    // ------------------------------------------------------------ ekranai

    public function test_the_upload_screen_gives_the_script_its_limits_and_texts(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $this->store($album, $this->openOne($album, 'a.jpg', self::MB));
        $this->openOne($album, 'b.jpg', self::MB);

        $config = $this->asDevice($this->device)
            ->get(route('app.albums.show', ['album' => $album->id]))
            ->assertOk()
            ->assertSee('Vestuvės')
            ->viewData('config');

        $this->assertSame(['id' => $album->id, 'title' => 'Vestuvės'], $config['album']);
        $this->assertSame(['stored' => 1, 'stored_bytes' => self::MB, 'uploading' => 1, 'failed' => []], $config['progress']);
        $this->assertSame(25 * self::MB, $config['limits']['maxFileBytes']);
        $this->assertSame(['jpg', 'jpeg', 'heic', 'png', 'tif', 'tiff', 'gif'], $config['limits']['extensions']);
        $this->assertSame(50, $config['limits']['batchSize']);
        $this->assertContains($config['limits']['parallel'], [4, 5, 6]);
        $this->assertSame(__('ftdsk.status.uploading'), $config['texts']['uploading']);
    }

    public function test_the_upload_screen_leaves_settings_to_the_album_screen_but_keeps_access_at_hand(): void
    {
        $album = $this->createAlbum('Vestuvės');
        $link = fn (string $page): string => 'href="'.route('app.albums.'.$page, ['album' => $album->id]).'"';
        // Įkėlimas vyksta: „← Į albumą“ iš visų puslapių veda čia, o ne į albumo ekraną.
        $this->openOne($album, 'a.jpg', self::MB);

        $upload = $this->asDevice($this->device)->get(route('app.albums.show', ['album' => $album->id]))->assertOk()
            ->assertSee($link('photos'), false)
            ->assertSee(__('ftdsk.upload.album_link'))
            ->assertSee($link('access'), false)
            ->assertSee(__('ftdsk.access.link', ['mode' => AccessMode::Open->label()]));

        // Ką įkėlimo ekranas nustojo rodyti, albumo ekranas rodo ir be nė vienos paruoštos nuotraukos.
        $screen = $this->asDevice($this->device)->get(route('app.albums.photos', ['album' => $album->id]))->assertOk()
            ->assertSee(route('app.albums.access', ['album' => $album->id]).'#pin', false);

        foreach (['details', 'cover', 'delete', 'order'] as $page) {
            $upload->assertDontSee($link($page), false);
            $screen->assertSee($link($page), false);
        }
    }

    public function test_the_new_album_screen_opens_without_an_album(): void
    {
        $config = $this->asDevice($this->device)
            ->get(route('app.albums.create'))
            ->assertOk()
            ->assertSee(__('ftdsk.upload.drop'))
            ->viewData('config');

        $this->assertNull($config['album']);
        $this->assertSame(0, Album::query()->count());
    }

    public function test_the_upload_screen_offers_both_a_folder_and_single_files(): void
    {
        $this->asDevice($this->device)
            ->get(route('app.albums.create'))
            ->assertOk()
            ->assertSee(__('ftdsk.upload.pick'))
            ->assertSee(__('ftdsk.upload.pick_files'))
            ->assertSee('<input class="visually-hidden" id="upload-pick" type="file" webkitdirectory multiple>', false)
            ->assertSee('<input class="visually-hidden" id="upload-pick-files" type="file" multiple>', false);
    }

    public function test_the_album_list_shows_progress_with_the_shared_status_words(): void
    {
        $uploading = $this->createAlbum('Keliamas');
        $this->store($uploading, $this->openOne($uploading, 'a.jpg', self::MB));
        $this->openOne($uploading, 'b.jpg', self::MB);

        $processing = $this->createAlbum('Apdorojamas');
        $this->store($processing, $this->openOne($processing, 'a.jpg', self::MB));

        $this->createAlbum('Tuščias');

        $this->asDevice($this->signIn())->get(route('app.albums'))->assertOk()->assertDontSee('Keliamas');

        $this->asDevice($this->device)
            ->get(route('app.albums'))
            ->assertOk()
            ->assertSeeInOrder(['Tuščias', 'Apdorojamas', 'Apdorojama', 'Keliamas', '1 iš 2', 'Keliama']);
    }

    // ------------------------------------------------------------ pagalbinės

    /**
     * @return array{name: string, size: int}
     */
    private function file(string $name, int $size = self::MB): array
    {
        return ['name' => $name, 'size' => $size];
    }

    /**
     * @return list<array{name: string, size: int}>
     */
    private function files(int $count, int $size = self::MB): array
    {
        return array_map(fn (int $n) => $this->file(sprintf('IMG_%04d.jpg', $n), $size), range(1, $count));
    }

    /** Galerija, kurioje visa Free riba (15 GB) įkelta ir ištrinta. */
    private function fullAndEmptied(): Album
    {
        config(['ftdsk.upload.max_file_bytes' => 20 * 1024 * self::MB]);
        $album = $this->createAlbum('Vestuvės');
        $photo = $this->openOne($album, 'a.jpg', 15 * 1024 * self::MB);
        $this->store($album, $photo);
        app(PhotoTransitions::class)->delete($album, [$photo->id]);

        return $album;
    }

    private function createAlbum(string $title): Album
    {
        $id = $this->asDevice($this->device)
            ->postJson(route('app.albums.store'), ['title' => $title])
            ->assertCreated()
            ->json('id');

        return Album::query()->findOrFail($id);
    }

    /**
     * @param  list<array{name: string, size: int}>  $files
     * @return TestResponse<Response>
     */
    private function plan(Album $album, array $files): TestResponse
    {
        return $this->asDevice($this->device)
            ->postJson(route('app.albums.uploads.plan', ['album' => $album->id]), ['files' => $files]);
    }

    /**
     * @param  list<array{name: string, size: int}>  $files
     * @return TestResponse<Response>
     */
    private function open(Album $album, array $files): TestResponse
    {
        return $this->asDevice($this->device)
            ->postJson(route('app.albums.uploads.open', ['album' => $album->id]), ['files' => $files]);
    }

    private function openOne(Album $album, string $name, int $size): Photo
    {
        $id = $this->open($album, [$this->file($name, $size)])->assertOk()->json('files.0.photo');

        return Photo::query()->findOrFail($id);
    }

    /**
     * @return TestResponse<Response>
     */
    private function confirm(Album $album, Photo $photo): TestResponse
    {
        return $this->asDevice($this->device)
            ->postJson(route('app.albums.photos.uploaded', ['album' => $album->id, 'photo' => $photo->id]));
    }

    /**
     * Naršyklė įkėlė failą tokio dydžio, kokį deklaravo, ir pranešė serveriui.
     *
     * @return TestResponse<Response>
     */
    private function store(Album $album, Photo $photo): TestResponse
    {
        $this->originals->put($photo->original_key, $photo->bytes_declared);

        return $this->confirm($album, $photo)->assertOk()->assertJson(['stored' => true]);
    }
}
