<?php

namespace Tests\Feature;

use App\Jobs\ArchiveOriginal;
use App\Models\Photo;
use App\Models\Preview;
use App\Services\ArchiveProblems;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 6b: komanda, kuri pastato kopijavimo užduotis, ir jos tvarkaraštis (D-110).
 */
class ArchiveOriginalsCommandTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_it_queues_a_job_only_for_ready_photos_without_a_copy(): void
    {
        $waiting = $this->uploaded('a.jpg');
        $archived = $this->uploaded('b.jpg');
        $this->markCopied($archived);
        $deleted = $this->uploaded('c.jpg');
        Photo::query()->whereKey($deleted->id)->update(['deleted_at' => now()]);
        // Dar apdorojama: kopijuoti nėra ką.
        $this->accepted('d.jpg', random_bytes(50));

        $this->artisan('ftdsk:archive-originals')
            ->expectsOutput('pending: 1')
            ->expectsOutput('queued: 1')
            ->assertSuccessful();

        Queue::assertPushed(ArchiveOriginal::class, 1);
        Queue::assertPushed(ArchiveOriginal::class, fn (ArchiveOriginal $job) => $job->photoId === $waiting->id && $job->connection === 'archive');
    }

    public function test_a_limit_that_is_not_a_positive_number_is_refused(): void
    {
        $this->uploaded('a.jpg');

        $this->artisan('ftdsk:archive-originals', ['--limit' => '0'])->assertFailed();
        $this->artisan('ftdsk:archive-originals', ['--limit' => 'abc'])->assertFailed();

        Queue::assertNotPushed(ArchiveOriginal::class);
    }

    public function test_a_dry_run_queues_nothing(): void
    {
        $this->uploaded('a.jpg');

        $this->artisan('ftdsk:archive-originals', ['--dry-run' => true])
            ->expectsOutput('would queue: 1')
            ->assertSuccessful();

        Queue::assertNotPushed(ArchiveOriginal::class);
    }

    public function test_the_album_option_limits_the_photos(): void
    {
        $inAlbum = $this->uploaded('a.jpg');
        $other = $this->publishedAlbum('Krikštynos');
        $elsewhere = $this->uploaded('b.jpg');
        Photo::query()->whereKey($elsewhere->id)->update(['album_id' => $other->id]);

        $this->artisan('ftdsk:archive-originals', ['--album' => $this->album->id])->assertSuccessful();

        Queue::assertPushed(ArchiveOriginal::class, 1);
        Queue::assertPushed(ArchiveOriginal::class, fn (ArchiveOriginal $job) => $job->photoId === $inAlbum->id);
    }

    public function test_one_run_queues_no_more_than_the_batch_and_the_oldest_go_first(): void
    {
        $first = $this->uploaded('a.jpg');
        $this->uploaded('b.jpg');
        $this->uploaded('c.jpg');
        config(['ftdsk.archive.copy.dispatch_batch' => 2]);

        $this->artisan('ftdsk:archive-originals')
            ->expectsOutput('pending: 3')
            ->expectsOutput('queued: 2')
            ->assertSuccessful();

        Queue::assertPushed(ArchiveOriginal::class, 2);
        Queue::assertPushed(ArchiveOriginal::class, fn (ArchiveOriginal $job) => $job->photoId === $first->id);
    }

    public function test_a_photo_paused_after_an_error_is_not_queued_again_until_the_pause_ends(): void
    {
        $broken = $this->uploaded('a.jpg');
        $fine = $this->uploaded('b.jpg');
        app(ArchiveProblems::class)->record($broken->id, RuntimeException::class, 'x');

        $this->artisan('ftdsk:archive-originals')
            ->expectsOutput('paused after an error: 1')
            ->expectsOutput('queued: 1')
            ->assertSuccessful();

        Queue::assertPushed(ArchiveOriginal::class, 1);
        Queue::assertPushed(ArchiveOriginal::class, fn (ArchiveOriginal $job) => $job->photoId === $fine->id);
    }

    public function test_nothing_is_queued_while_the_archive_store_is_known_to_be_down(): void
    {
        $this->uploaded('a.jpg');
        app(ArchiveProblems::class)->openBreaker();

        $this->artisan('ftdsk:archive-originals')
            ->expectsOutput('pending: 1')
            ->assertSuccessful();

        Queue::assertNotPushed(ArchiveOriginal::class);
    }

    public function test_the_oldest_waiting_time_is_when_the_previews_were_made_not_the_last_change(): void
    {
        $photo = $this->uploaded('a.jpg');
        $readySince = (string) Preview::query()->where('photo_id', $photo->id)->min('created_at');
        $this->travel(3)->hours();
        // Vėlesnis pakeitimas senos nuotraukos „šviežesne“ nepadaro.
        $photo->forceFill(['width' => 1])->save();

        $this->artisan('ftdsk:archive-originals', ['--dry-run' => true])
            ->expectsOutput('oldest waiting since: '.$readySince)
            ->assertSuccessful();
    }

    public function test_the_schedule_runs_every_fifteen_minutes_and_only_when_enabled(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ftdsk:archive-originals'));

        $this->assertNotNull($event);
        $this->assertSame('*/15 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);

        config(['ftdsk.archive.copy.enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));

        config(['ftdsk.archive.copy.enabled' => true]);
        $this->assertTrue($event->filtersPass($this->app));
    }

    public function test_the_schedule_is_off_by_default_so_a_local_env_pointing_at_real_storage_copies_nothing(): void
    {
        $env = (string) file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^ARCHIVE_COPY_ENABLED=false$/m', $env);
        $this->assertStringContainsString("env('ARCHIVE_COPY_ENABLED', false)", (string) file_get_contents(base_path('config/ftdsk.php')));
    }

    private function markCopied(Photo $photo): void
    {
        // Ne per PhotoTransitions: čia reikia tik jau nukopijuotos nuotraukos būsenos.
        Photo::query()->whereKey($photo->id)->update(['archived_at' => now()]);
    }
}
