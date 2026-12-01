<?php

namespace Tests\Feature;

use App\Enums\PhotoStatus;
use App\Jobs\ArchiveOriginal;
use App\Models\Photo;
use App\Services\ArchiveProblems;
use App\Services\PhotoArchiver;
use App\Services\PhotoTransitions;
use App\Storage\ArchiveMismatch;
use App\Storage\ArchiveStore;
use App\Storage\OriginalMismatch;
use App\Storage\OriginalStoreUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\Support\FakeArchiveStore;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 6b: vienos nuotraukos originalo kopija į antrą saugyklą (D-110, D-167) ir jos užduotis.
 */
class ArchiveOriginalTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private FakeArchiveStore $archive;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();

        $this->archive = new FakeArchiveStore;
        $this->app->instance(ArchiveStore::class, $this->archive);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_the_job_takes_its_connection_and_limits_from_the_configuration(): void
    {
        $job = new ArchiveOriginal('photo');

        $this->assertSame(
            ['archive', 6, 1, 600, 3600, true, true, 'photo'],
            [$job->connection, $job->tries, $job->maxExceptions, $job->timeout, $job->uniqueFor, $job->failOnTimeout, $job->countCrashesAsExceptions, $job->uniqueId()],
        );

        config(['ftdsk.archive.copy.tries' => 2, 'ftdsk.archive.copy.timeout_seconds' => 30, 'ftdsk.archive.copy.connection' => 'other']);
        $other = new ArchiveOriginal('photo');

        $this->assertSame(['other', 2, 30], [$other->connection, $other->tries, $other->timeout]);
    }

    public function test_the_original_is_copied_under_the_same_key_and_marked_archived(): void
    {
        $photo = $this->uploaded('a.jpg', 5000);
        $body = $this->originals->contents[$photo->original_key];

        $this->archiver()->archive($photo);

        $this->assertSame([$photo->original_key => $body], $this->archive->contents);
        $this->assertNotNull($photo->refresh()->archived_at);
        $this->assertSame(PhotoStatus::Ready, $photo->status);
        // Originalas nepaliestas.
        $this->assertSame($body, $this->originals->contents[$photo->original_key]);
    }

    public function test_an_already_archived_photo_is_not_copied_again(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->archiver()->archive($photo);
        $stamp = $photo->refresh()->archived_at;
        $this->archive->puts = 0;

        $this->archiver()->archive($photo);

        $this->assertSame(0, $this->archive->puts);
        $this->assertTrue($stamp->equalTo($photo->refresh()->archived_at));
    }

    public function test_a_photo_that_is_not_ready_or_is_deleted_is_left_alone(): void
    {
        $processing = $this->accepted('p.jpg', random_bytes(100));
        $deleted = $this->uploaded('d.jpg');
        Photo::query()->whereKey($deleted->id)->update(['deleted_at' => now()]);

        $this->archiver()->archive($processing);
        $this->archiver()->archive($deleted->refresh());

        $this->assertSame(0, $this->archive->puts);
        $this->assertNull($processing->refresh()->archived_at);
        $this->assertNull($deleted->refresh()->archived_at);
    }

    public function test_an_original_that_no_longer_matches_the_database_is_not_copied(): void
    {
        $photo = $this->uploaded('a.jpg', 100);
        // Tokio pat dydžio, bet kitoks turinys: suma nesutampa.
        $this->originals->putContents($photo->original_key, random_bytes(100));

        try {
            $this->archiver()->archive($photo);
            $this->fail('OriginalMismatch expected.');
        } catch (OriginalMismatch) {
            $this->assertSame(0, $this->archive->puts);
            $this->assertSame([], $this->archive->contents);
            $this->assertNull($photo->refresh()->archived_at);
        }
    }

    public function test_a_longer_original_is_a_mismatch_but_a_shorter_one_is_a_store_problem(): void
    {
        $photo = $this->uploaded('a.jpg', 100);

        // Daugiau, nei priimta: tai jau kitas failas.
        $this->originals->putContents($photo->original_key, random_bytes(101));
        try {
            $this->archiver()->archive($photo);
            $this->fail('OriginalMismatch expected.');
        } catch (OriginalMismatch) {
            $this->assertSame(0, $this->archive->puts);
        }

        // Mažiau: greičiausiai nutrūko skaitymas, bandoma vėliau (kaip ZIP sudarymas).
        $this->originals->putContents($photo->original_key, random_bytes(99));
        try {
            $this->archiver()->archive($photo);
            $this->fail('OriginalStoreUnavailable expected.');
        } catch (OriginalStoreUnavailable) {
            $this->assertSame(0, $this->archive->puts);
            $this->assertNull($photo->refresh()->archived_at);
        }
    }

    public function test_a_copy_that_reads_back_differently_is_not_marked_archived(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->archive->corruptNextWrite = true;

        try {
            $this->archiver()->archive($photo);
            $this->fail('ArchiveMismatch expected.');
        } catch (ArchiveMismatch) {
            // 3 invariantas: be sutampančios sumos archived_at nededamas, o po galutiniu raktu nieko nėra.
            $this->assertNull($photo->refresh()->archived_at);
            $this->assertSame([], $this->archive->contents);
        }
    }

    public function test_a_different_object_already_under_the_key_is_never_overwritten(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->archive->place($photo->original_key, 'someone else');

        try {
            $this->archiver()->archive($photo);
            $this->fail('ArchiveMismatch expected.');
        } catch (ArchiveMismatch $exception) {
            $this->assertTrue($exception->existing);
            $this->assertSame('someone else', $this->archive->contents[$photo->original_key]);
            $this->assertNull($photo->refresh()->archived_at);
        }
    }

    public function test_a_repeated_run_after_the_copy_was_stored_but_not_marked_just_marks_it(): void
    {
        $photo = $this->uploaded('a.jpg');
        $body = $this->originals->contents[$photo->original_key];
        // Procesas nutrūko po įrašymo, bet prieš archived_at.
        $this->archive->place($photo->original_key, $body);

        $this->archiver()->archive($photo);

        $this->assertNotNull($photo->refresh()->archived_at);
        $this->assertSame($body, $this->archive->contents[$photo->original_key]);
    }

    public function test_the_job_copies_and_ignores_a_photo_that_is_gone(): void
    {
        $photo = $this->uploaded('a.jpg');

        (new ArchiveOriginal('missing'))->handle($this->archiver(), app(ArchiveProblems::class));
        $this->assertSame(0, $this->archive->puts);

        (new ArchiveOriginal($photo->id))->handle($this->archiver(), app(ArchiveProblems::class));
        $this->assertNotNull($photo->refresh()->archived_at);
    }

    public function test_an_unavailable_archive_postpones_the_job_and_stops_further_attempts(): void
    {
        $photo = $this->uploaded('a.jpg');
        $other = $this->uploaded('b.jpg');
        $this->archive->down = true;
        $problems = app(ArchiveProblems::class);

        $job = (new ArchiveOriginal($photo->id))->withFakeQueueInteractions();
        $job->handle($this->archiver(), $problems);

        $job->assertReleased((int) config('ftdsk.archive.copy.unavailable_release_seconds'));
        $this->assertNull($photo->refresh()->archived_at);
        $this->assertFalse($problems->paused($photo->id), 'Neprieinama saugykla nėra nuotraukos problema.');
        $this->assertTrue($problems->breakerOpen());
        $this->assertSame(1, $this->archive->puts);

        // Kol jungiklis atidarytas, kita nuotrauka net nebandoma: nei ryšio, nei nebaigto *.part failo.
        $next = (new ArchiveOriginal($other->id))->withFakeQueueInteractions();
        $next->handle($this->archiver(), $problems);

        $next->assertReleased((int) config('ftdsk.archive.copy.unavailable_release_seconds'));
        $this->assertSame(1, $this->archive->puts);
    }

    public function test_after_the_breaker_closes_the_copy_goes_through(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->archive->down = true;
        (new ArchiveOriginal($photo->id))->withFakeQueueInteractions()->handle($this->archiver(), app(ArchiveProblems::class));

        Cache::flush();
        $this->archive->down = false;
        (new ArchiveOriginal($photo->id))->handle($this->archiver(), app(ArchiveProblems::class));

        $this->assertNotNull($photo->refresh()->archived_at);
    }

    public function test_an_unavailable_original_store_postpones_the_job_without_opening_the_breaker(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->originals->down = true;
        $problems = app(ArchiveProblems::class);

        $job = (new ArchiveOriginal($photo->id))->withFakeQueueInteractions();
        $job->handle($this->archiver(), $problems);

        $job->assertReleased((int) config('ftdsk.archive.copy.unavailable_release_seconds'));
        $this->assertFalse($problems->breakerOpen());
        $this->assertSame(0, $this->archive->puts);
        $this->assertNull($photo->refresh()->archived_at);
    }

    public function test_a_real_failure_marks_the_photo_as_a_problem_without_touching_it(): void
    {
        $photo = $this->uploaded('a.jpg', 100);
        $this->originals->putContents($photo->original_key, random_bytes(100));
        $problems = app(ArchiveProblems::class);
        Log::spy();

        $job = new ArchiveOriginal($photo->id);

        try {
            $job->handle($this->archiver(), $problems);
            $this->fail('OriginalMismatch expected.');
        } catch (OriginalMismatch $exception) {
            // Taip elgiasi eilė: išimtis išmetama iš handle() ir kviečiama failed().
            $job->failed($exception);
        }

        $this->assertTrue($problems->paused($photo->id));
        $this->assertSame(OriginalMismatch::class, $problems->of($photo->id)['reason']);
        $this->assertNull($photo->refresh()->archived_at);
        $this->assertSame(PhotoStatus::Ready, $photo->status);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_postponing_too_often_is_not_a_problem_with_the_photo(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->archive->down = true;
        $job = (new ArchiveOriginal($photo->id))->withFakeQueueInteractions();
        $job->handle($this->archiver(), app(ArchiveProblems::class));

        // Visi bandymai išeikvoti atidėjimams: eilė meta MaxAttemptsExceededException.
        $job->failed(new MaxAttemptsExceededException('too many'));

        $this->assertFalse(app(ArchiveProblems::class)->paused($photo->id));
    }

    public function test_a_crash_or_a_timeout_is_a_problem_with_the_photo_not_a_postponement(): void
    {
        $crashed = $this->uploaded('a.jpg');
        $slow = $this->uploaded('b.jpg');
        $problems = app(ArchiveProblems::class);

        // Be atidėjimo žymos: bandymai pasibaigė dėl proceso žūties (OOM, SIGKILL), ne dėl neprieinamos saugyklos.
        (new ArchiveOriginal($crashed->id))->failed(new MaxAttemptsExceededException('crashed'));
        // TimeoutExceededException yra MaxAttemptsExceededException vaikas, bet tai ne atidėjimas.
        $postponed = (new ArchiveOriginal($slow->id))->withFakeQueueInteractions();
        $this->archive->down = true;
        $postponed->handle($this->archiver(), $problems);
        $postponed->failed(new TimeoutExceededException('too slow'));

        $this->assertTrue($problems->paused($crashed->id));
        $this->assertTrue($problems->paused($slow->id));
    }

    public function test_a_problem_mark_expires_after_the_configured_pause(): void
    {
        $problems = app(ArchiveProblems::class);

        $problems->record('photo', RuntimeException::class, 'x');
        $this->assertTrue($problems->paused('photo'));

        $this->travel((int) config('ftdsk.archive.copy.problem_pause_seconds') + 1)->seconds();

        $this->assertFalse($problems->paused('photo'));
    }

    public function test_the_archived_mark_is_not_written_for_a_checksum_the_database_no_longer_has(): void
    {
        $photo = $this->uploaded('a.jpg');

        app(PhotoTransitions::class)->markArchived($photo, str_repeat('0', 64));
        $this->assertNull($photo->refresh()->archived_at);

        app(PhotoTransitions::class)->markArchived($photo, (string) $photo->sha256);
        $this->assertNotNull($photo->refresh()->archived_at);
    }

    public function test_the_archived_mark_leaves_updated_at_alone_so_the_album_still_settles_on_time(): void
    {
        $photo = $this->uploaded('a.jpg');
        Photo::query()->whereKey($photo->id)->update(['updated_at' => now()->subHour()]);
        $before = $photo->refresh()->updated_at;

        app(PhotoTransitions::class)->markArchived($photo, (string) $photo->sha256);

        $this->assertNotNull($photo->refresh()->archived_at);
        $this->assertTrue($before->equalTo($photo->updated_at));
    }

    public function test_the_archived_mark_is_written_for_a_photo_deleted_while_it_was_being_copied(): void
    {
        $photo = $this->uploaded('a.jpg');
        Photo::query()->whereKey($photo->id)->update(['deleted_at' => now()]);

        app(PhotoTransitions::class)->markArchived($photo, (string) $photo->sha256);

        $this->assertNotNull($photo->refresh()->archived_at);
    }

    public function test_the_archived_mark_is_not_written_for_a_photo_that_is_not_ready(): void
    {
        $photo = $this->accepted('p.jpg', 'body');

        app(PhotoTransitions::class)->markArchived($photo, hash('sha256', 'body'));

        $this->assertNull($photo->refresh()->archived_at);
    }

    private function archiver(): PhotoArchiver
    {
        return app(PhotoArchiver::class);
    }
}
