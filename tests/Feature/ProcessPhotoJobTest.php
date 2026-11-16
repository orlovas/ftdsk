<?php

namespace Tests\Feature;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\PhotoProcessor;
use App\Services\PhotoTransitions;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Apdorojimo užduotis: eilė, bandymų skaičius ir pauzė iš konfigūracijos; po paskutinio bandymo „failed“ (D-029).
 */
class ProcessPhotoJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_job_takes_the_queue_tries_and_pause_from_the_configuration(): void
    {
        $job = new ProcessPhoto('photo');

        $this->assertSame('previews', $job->queue);
        $this->assertSame(3, $job->tries);
        $this->assertSame(60, $job->backoff());
        $this->assertSame(120, $job->timeout);
        $this->assertTrue($job->failOnTimeout);

        config(['ftdsk.processing.tries' => 5, 'ftdsk.processing.retry_after_seconds' => 10, 'ftdsk.processing.queue' => 'other']);
        $other = new ProcessPhoto('photo');

        $this->assertSame(5, $other->tries);
        $this->assertSame(10, $other->backoff());
        $this->assertSame('other', $other->queue);
    }

    public function test_the_job_retry_window_is_longer_than_its_timeout(): void
    {
        // Kitaip eilė užduotį atiduotų antram darbuotojui, kol pirmasis dar dirba.
        $this->assertGreaterThan(
            (int) config('ftdsk.processing.timeout_seconds'),
            (int) config('queue.connections.database.retry_after'),
        );
    }

    public function test_after_the_last_attempt_the_photo_becomes_failed(): void
    {
        $photo = $this->processingPhoto();

        (new ProcessPhoto($photo->id))->failed(new RuntimeException('Premature end of input file'));

        $this->assertSame(PhotoStatus::Failed, $photo->refresh()->status);
        $this->assertSame(0, $photo->album->account->refresh()->bytes_originals);
    }

    public function test_a_photo_that_no_longer_exists_is_not_an_error(): void
    {
        $job = new ProcessPhoto('01JNOSUCHPHOTO000000000000');

        $job->handle(app(PhotoProcessor::class));
        $job->failed(new RuntimeException('late'));

        $this->assertSame(0, Photo::query()->count());
    }

    private function processingPhoto(): Photo
    {
        $album = app(AlbumCreator::class)->createDraft($this->accountOf($this->signIn()), 'Vestuvės');
        $transitions = app(PhotoTransitions::class);

        $photo = $transitions->startUpload($album, new DeclaredFile('IMG_0001.jpg', 5000), now()->addHour());
        $this->originals->put($photo->original_key, 5000);

        return $transitions->verifyUpload($photo);
    }
}
