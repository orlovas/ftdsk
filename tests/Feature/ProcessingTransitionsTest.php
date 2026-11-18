<?php

namespace Tests\Feature;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhoto;
use App\Models\Album;
use App\Models\Photo;
use App\Processing\ProcessingResult;
use App\Processing\StoredPreview;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Nuotraukos būsenos po įkėlimo: processing → ready, failed arba rejected (D-029) ir užduoties pastatymas.
 */
class ProcessingTransitionsTest extends TestCase
{
    use RefreshDatabase;

    private Album $album;

    private PhotoTransitions $transitions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->album = app(AlbumCreator::class)->createDraft($this->accountOf($this->signIn()), 'Vestuvės');
        $this->transitions = app(PhotoTransitions::class);
    }

    public function test_accepting_an_upload_queues_exactly_one_processing_job(): void
    {
        $photo = $this->uploading('IMG_0001.jpg', 1000);
        $this->originals->put($photo->original_key, 1000);

        $this->transitions->verifyUpload($photo);
        $this->transitions->verifyUpload($photo);

        Queue::assertPushed(ProcessPhoto::class, 1);
        Queue::assertPushed(ProcessPhoto::class, fn (ProcessPhoto $job) => $job->photoId === $photo->id && $job->queue === 'previews');
    }

    public function test_a_failed_check_queues_nothing(): void
    {
        $missing = $this->uploading('missing.jpg', 1000);
        $wrongSize = $this->uploading('wrong.jpg', 1000);
        $this->originals->put($wrongSize->original_key, 999);

        $this->transitions->verifyUpload($missing);
        $this->transitions->verifyUpload($wrongSize);

        Queue::assertNothingPushed();
    }

    public function test_marking_ready_records_hashes_dimensions_colour_and_variants(): void
    {
        $photo = $this->processing('IMG_0001.jpg', 5000);

        $ready = $this->transitions->markReady($photo, $this->processingResult($photo));

        $this->assertSame(PhotoStatus::Ready, $ready->status);

        $photo->refresh();

        $this->assertSame(PhotoStatus::Ready, $photo->status);
        $this->assertSame('1c291ca3', $photo->crc32);
        $this->assertSame(str_repeat('ab', 32), $photo->sha256);
        $this->assertSame(6000, $photo->width);
        $this->assertSame(4000, $photo->height);
        $this->assertSame('#807a4e', $photo->avg_color);
        $this->assertEquals(
            ['thumb' => [$this->previewKey($photo, 'thumb', 'webp'), 12000], 'view' => [$this->previewKey($photo, 'view', 'jpg'), 340000]],
            $photo->previews()->get()->mapWithKeys(fn ($preview) => [$preview->variant => [$preview->key, $preview->bytes]])->all(),
        );
        // Priimtas originalas apimties nekeičia: ji skaičiuojama jau nuo priėmimo.
        $this->assertSame(5000, $this->album->account->refresh()->bytes_originals);
    }

    public function test_marking_ready_twice_changes_nothing(): void
    {
        $photo = $this->processing('IMG_0001.jpg', 5000);

        $this->transitions->markReady($photo, $this->processingResult($photo));
        $this->transitions->markReady($photo, $this->processingResult($photo, sha: str_repeat('cd', 32)));

        $this->assertSame(str_repeat('ab', 32), $photo->refresh()->sha256);
        $this->assertSame(2, $photo->previews()->count());
    }

    public function test_a_rejected_photo_no_longer_counts_towards_the_quota(): void
    {
        $kept = $this->processing('keep.jpg', 3000);
        $photo = $this->processing('notes.jpg', 5000);
        Log::spy();

        $this->transitions->reject($photo, 'unknown file signature');

        $this->assertSame(PhotoStatus::Rejected, $photo->refresh()->status);
        $this->assertSame(3000, $this->album->account->refresh()->bytes_originals);
        $this->assertSame(PhotoStatus::Processing, $kept->refresh()->status);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_failed_photo_no_longer_counts_towards_the_quota_and_is_logged(): void
    {
        $photo = $this->processing('broken.jpg', 5000);
        Log::spy();

        $this->transitions->failProcessing($photo, 'Premature end of input file');

        $this->assertSame(PhotoStatus::Failed, $photo->refresh()->status);
        $this->assertSame(0, $this->album->account->refresh()->bytes_originals);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_the_account_total_always_equals_the_stored_photos(): void
    {
        $ready = $this->processing('a.jpg', 1000);
        $rejected = $this->processing('b.jpg', 2000);
        $failed = $this->processing('c.jpg', 4000);
        $this->processing('d.jpg', 8000);

        $this->transitions->markReady($ready, $this->processingResult($ready));
        $this->transitions->reject($rejected, 'signature');
        $this->transitions->failProcessing($failed, 'decoder');

        $this->assertSame(1000 + 8000, $this->album->account->refresh()->bytes_originals);
    }

    public function test_a_photo_replaced_while_it_was_processing_is_left_alone(): void
    {
        $old = $this->processing('IMG_0001.jpg', 5000);
        $new = $this->processing('IMG_0001.jpg', 6000);

        $this->assertNotNull($old->refresh()->deleted_at);
        $this->assertSame(6000, $this->album->account->refresh()->bytes_originals);

        $this->transitions->markReady($old, $this->processingResult($old));
        $this->transitions->failProcessing($old, 'late failure');

        $this->assertSame(PhotoStatus::Processing, $old->refresh()->status);
        $this->assertSame(0, $old->previews()->count());
        // Apimtis antrą kartą nesumažinta.
        $this->assertSame(6000, $this->album->account->refresh()->bytes_originals);
        $this->assertSame(PhotoStatus::Processing, $new->refresh()->status);
    }

    public function test_photos_that_are_not_processing_are_ignored(): void
    {
        $uploading = $this->uploading('IMG_0001.jpg', 1000);

        $this->transitions->markReady($uploading, $this->processingResult($uploading));
        $this->transitions->reject($uploading, 'x');
        $this->transitions->failProcessing($uploading, 'x');

        $this->assertSame(PhotoStatus::Uploading, $uploading->refresh()->status);
        $this->assertSame(0, $uploading->previews()->count());
    }

    public function test_retrying_touches_only_failed_photos(): void
    {
        $processing = $this->processing('still.jpg', 4000);
        $failed = $this->processing('broken.jpg', 5000);
        $this->transitions->failProcessing($failed, 'x');
        $deleted = $this->processing('gone.jpg', 6000);
        $this->transitions->failProcessing($deleted, 'x');
        $deleted->forceFill(['deleted_at' => now()])->save();

        $this->transitions->retryFailed($processing);
        $this->transitions->retryFailed($deleted);

        $this->assertSame(PhotoStatus::Processing, $processing->refresh()->status);
        $this->assertSame(PhotoStatus::Failed, $deleted->refresh()->status);
        $this->assertSame(4000, $this->album->account->refresh()->bytes_originals);

        $this->transitions->retryFailed($failed);

        $this->assertSame(PhotoStatus::Processing, $failed->refresh()->status);
        $this->assertSame(9000, $this->album->account->refresh()->bytes_originals);
    }

    public function test_a_failed_upload_is_not_brought_back_by_a_retry(): void
    {
        // Objekto saugykloje nėra: tikrinimas nepavyksta ir bytes lieka tuščias.
        $failed = $this->transitions->verifyUpload($this->uploading('never.jpg', 1000));

        $this->assertSame(PhotoStatus::Failed, $failed->status);
        $this->assertNull($failed->bytes);

        $this->transitions->retryFailed($failed);

        $this->assertSame(PhotoStatus::Failed, $failed->refresh()->status);
        $this->assertSame(0, $this->album->account->refresh()->bytes_originals);
        Queue::assertNothingPushed();
    }

    private function uploading(string $name, int $bytes): Photo
    {
        return $this->transitions->startUpload(
            $this->album,
            new DeclaredFile($name, $bytes),
            now()->addMinutes((int) config('ftdsk.upload.url_ttl_minutes')),
        );
    }

    private function processing(string $name, int $bytes): Photo
    {
        $photo = $this->uploading($name, $bytes);
        $this->originals->put($photo->original_key, $bytes);

        return $this->transitions->verifyUpload($photo);
    }

    private function previewKey(Photo $photo, string $variant, string $extension): string
    {
        return Photo::previewKey($photo->album_id, $photo->id, $variant, 'aaaaaaaaaaaaaaaa', $extension);
    }

    private function processingResult(Photo $photo, string $sha = ''): ProcessingResult
    {
        return new ProcessingResult(
            '1c291ca3',
            $sha === '' ? str_repeat('ab', 32) : $sha,
            6000,
            4000,
            '#807a4e',
            [
                new StoredPreview('thumb', $this->previewKey($photo, 'thumb', 'webp'), 12000),
                new StoredPreview('view', $this->previewKey($photo, 'view', 'jpg'), 340000),
            ],
        );
    }
}
