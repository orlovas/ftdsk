<?php

namespace Tests\Feature;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use App\Uploads\DeclaredFile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ftdsk:process-pending: užstrigusioms „processing“ nuotraukoms pastato apdorojimo užduotis.
 */
class ProcessPendingTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_old_processing_photos_without_a_deleted_mark_are_queued(): void
    {
        $this->travelTo('2026-11-16 12:00:00');
        $album = app(AlbumCreator::class)->createDraft($this->accountOf($this->signIn()), 'Vestuvės');
        $transitions = app(PhotoTransitions::class);

        $stuck = $this->accepted($transitions, $album, 'stuck.jpg');
        $replaced = $this->accepted($transitions, $album, 'same.jpg');

        $this->travel(40)->minutes();
        $fresh = $this->accepted($transitions, $album, 'fresh.jpg');
        $replacement = $this->accepted($transitions, $album, 'same.jpg');
        $uploading = $transitions->startUpload($album, new DeclaredFile('uploading.jpg', 10), now()->addHour());
        Queue::fake();
        // Gyvos užduoties užraktai (ShouldBeUnique) čia seniai pasibaigę: užduotys niekada nebuvo vykdomos.
        Cache::flush();

        $this->artisan('ftdsk:process-pending')->expectsOutput('queued: 1')->assertSuccessful();

        Queue::assertPushed(ProcessPhoto::class, 1);
        Queue::assertPushed(ProcessPhoto::class, fn (ProcessPhoto $job) => $job->photoId === $stuck->id);
        $this->assertNotNull($replaced->refresh()->deleted_at);
        $this->assertNull($fresh->refresh()->deleted_at);
        $this->assertNull($replacement->refresh()->deleted_at);
        $this->assertSame('uploading', $uploading->refresh()->status->value);
    }

    public function test_the_command_runs_every_configured_number_of_minutes_and_cannot_block_itself_for_a_day(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ftdsk:process-pending'));

        $this->assertNotNull($event);
        $this->assertSame('*/'.config('ftdsk.processing.pending_check_every_minutes').' * * * *', $event->expression);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
    }

    public function test_a_failed_upload_is_not_requeued_with_the_failed_option(): void
    {
        $album = app(AlbumCreator::class)->createDraft($this->accountOf($this->signIn()), 'Vestuvės');
        $transitions = app(PhotoTransitions::class);

        // Objekto saugykloje nėra: nepavykęs įkėlimas, bytes tuščias.
        $upload = $transitions->verifyUpload($transitions->startUpload($album, new DeclaredFile('never.jpg', 1000), now()->addHour()));
        $this->assertSame(PhotoStatus::Failed, $upload->status);
        Queue::fake();

        $this->artisan('ftdsk:process-pending', ['--failed' => true])->expectsOutput('requeued failed: 0')->assertSuccessful();

        $this->assertSame(PhotoStatus::Failed, $upload->refresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_failed_photos_come_back_only_with_the_failed_option(): void
    {
        $album = app(AlbumCreator::class)->createDraft($this->accountOf($this->signIn()), 'Vestuvės');
        $transitions = app(PhotoTransitions::class);

        $failed = $this->accepted($transitions, $album, 'broken.jpg');
        $transitions->failProcessing($failed, 'Premature end of input file');
        // Užduotys, pastatytos iki šio taško, į tikrinimą nepatenka; užraktai seniai nebegalioja.
        Queue::fake();
        Cache::flush();

        $this->artisan('ftdsk:process-pending', ['--older-than' => 0])->expectsOutput('queued: 0')->assertSuccessful();
        $this->assertSame(PhotoStatus::Failed, $failed->refresh()->status);
        Queue::assertNothingPushed();

        $this->artisan('ftdsk:process-pending', ['--failed' => true])->expectsOutput('requeued failed: 1')->assertSuccessful();

        $this->assertSame(PhotoStatus::Processing, $failed->refresh()->status);
        $this->assertSame(1000, $album->account->refresh()->bytes_originals);
        Queue::assertPushed(ProcessPhoto::class, 1);
        Queue::assertPushed(ProcessPhoto::class, fn (ProcessPhoto $job) => $job->photoId === $failed->id);
    }

    private function accepted(PhotoTransitions $transitions, $album, string $name): Photo
    {
        $photo = $transitions->startUpload($album, new DeclaredFile($name, 1000), now()->addHour());
        $this->originals->put($photo->original_key, 1000);

        return $transitions->verifyUpload($photo);
    }
}
