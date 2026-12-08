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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\ComposeFiles;
use Tests\TestCase;

/**
 * Apdorojimo užduotis: eilė, bandymų skaičius ir pauzė iš konfigūracijos; po paskutinio bandymo „failed“ (D-029).
 */
class ProcessPhotoJobTest extends TestCase
{
    use ComposeFiles;
    use RefreshDatabase;

    public function test_the_job_takes_the_queue_tries_and_pause_from_the_configuration(): void
    {
        $job = new ProcessPhoto('photo');

        $this->assertSame('previews', $job->queue);
        $this->assertSame(60, $job->tries);
        $this->assertSame(3, $job->maxExceptions);
        $this->assertSame(60, $job->backoff());
        $this->assertSame(120, $job->timeout);
        $this->assertTrue($job->failOnTimeout);
        // Be šios žymos eilė nežino, kad procesas žuvo (OOM, segfault), ir kartotų žūtį 60 kartų.
        $this->assertTrue($job->countCrashesAsExceptions);

        config(['ftdsk.processing.max_attempts' => 7, 'ftdsk.processing.tries' => 5, 'ftdsk.processing.retry_after_seconds' => 10, 'ftdsk.processing.queue' => 'other']);
        $other = new ProcessPhoto('photo');

        $this->assertSame(7, $other->tries);
        $this->assertSame(5, $other->maxExceptions);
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

    #[DataProvider('composeFiles')]
    public function test_the_worker_service_listens_to_the_configured_queues(string $file): void
    {
        // Eilių pavadinimai yra config/ftdsk.php ir compose.yaml: jei jie išsiskiria, užduotys lieka be darbuotojo.
        // Ne komentaras ir ne panašus pavadinimas: tikslus argumentas darbuotojo komandoje. Laiškai pirmi, kad
        // prisijungimo nuorodų nelaikytų ilga apdorojimo eilė (D-073).
        // Trūkstamų variantų papildymas (D-283) – paskutinis, kad nestabdytų įkėlimų apdorojimo.
        $queues = (string) config('ftdsk.login.mail_queue').','.(string) config('ftdsk.processing.queue').','.(string) config('ftdsk.processing.backfill_queue');

        $this->assertMatchesRegularExpression(
            '/^\s+command:.*\'--queue='.preg_quote($queues, '/').'\'/m',
            (string) file_get_contents(base_path($file)),
        );
    }

    public function test_an_unavailable_store_postpones_the_job_without_failing_the_photo(): void
    {
        $photo = $this->processingPhoto();
        $this->originals->down = true;

        $job = (new ProcessPhoto($photo->id))->withFakeQueueInteractions();
        $job->handle(app(PhotoProcessor::class));

        $job->assertReleased((int) config('ftdsk.processing.unavailable_release_seconds'));
        $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status);
    }

    public function test_a_second_job_for_the_same_photo_is_not_queued_while_the_first_is_alive(): void
    {
        Cache::flush();

        ProcessPhoto::dispatch('01JPHOTOA000000000000000000');
        ProcessPhoto::dispatch('01JPHOTOA000000000000000000');
        ProcessPhoto::dispatch('01JPHOTOB000000000000000000');

        Queue::assertPushed(ProcessPhoto::class, 2);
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
