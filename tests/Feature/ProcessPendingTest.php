<?php

namespace Tests\Feature;

use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->travel(20)->minutes();
        $fresh = $this->accepted($transitions, $album, 'fresh.jpg');
        $replacement = $this->accepted($transitions, $album, 'same.jpg');
        $uploading = $transitions->startUpload($album, new DeclaredFile('uploading.jpg', 10), now()->addHour());
        Queue::fake();

        $this->artisan('ftdsk:process-pending')->expectsOutput('queued: 1')->assertSuccessful();

        Queue::assertPushed(ProcessPhoto::class, 1);
        Queue::assertPushed(ProcessPhoto::class, fn (ProcessPhoto $job) => $job->photoId === $stuck->id);
        $this->assertNotNull($replaced->refresh()->deleted_at);
        $this->assertNull($fresh->refresh()->deleted_at);
        $this->assertNull($replacement->refresh()->deleted_at);
        $this->assertSame('uploading', $uploading->refresh()->status->value);
    }

    private function accepted(PhotoTransitions $transitions, $album, string $name): Photo
    {
        $photo = $transitions->startUpload($album, new DeclaredFile($name, 1000), now()->addHour());
        $this->originals->put($photo->original_key, 1000);

        return $transitions->verifyUpload($photo);
    }
}
