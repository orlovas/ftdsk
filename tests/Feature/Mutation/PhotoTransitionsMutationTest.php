<?php

namespace Tests\Feature\Mutation;

use App\Enums\PhotoStatus;
use App\Exceptions\QuotaExceeded;
use App\Models\Photo;
use App\Models\Preview;
use App\Processing\ProcessingResult;
use App\Processing\StoredPreview;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

class PhotoTransitionsMutationTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_add_preview_persists_only_once_for_ready_non_deleted_photo_without_touching_updated_at(): void
    {
        $photo = $this->ready('a.jpg');
        $originalUpdatedAt = $photo->updated_at?->copy();
        $this->travel(10)->minutes();

        $web = new StoredPreview('web', Photo::previewKey($this->album->id, $photo->id, 'web', str_repeat('a', 16), 'jpg'), 4321);

        $this->assertTrue($this->transitions->addPreview($photo, $web));
        $row = Preview::query()->where('photo_id', $photo->id)->where('variant', 'web')->first();
        $this->assertNotNull($row);
        $this->assertSame($web->key, $row->key);
        $this->assertSame(4321, $row->bytes);
        $this->assertEquals($originalUpdatedAt, $photo->refresh()->updated_at);

        $duplicate = new StoredPreview('web', Photo::previewKey($this->album->id, $photo->id, 'web', str_repeat('b', 16), 'jpg'), 9999);
        $this->assertFalse($this->transitions->addPreview($photo, $duplicate));
        $this->assertSame(1, Preview::query()->where('photo_id', $photo->id)->where('variant', 'web')->count());
        $this->assertSame($web->key, $row->refresh()->key);
    }

    public function test_add_preview_refuses_non_ready_and_deleted_photos(): void
    {
        $uploading = $this->transitions->startUpload($this->album, new DeclaredFile('up.jpg', 1000), now()->addHour());
        $processing = $this->accepted('proc.jpg');
        $deletedReady = $this->ready('del.jpg');
        $this->transitions->delete($this->album, [$deletedReady->id]);

        foreach ([$uploading, $processing, $deletedReady] as $candidate) {
            $stored = new StoredPreview('web', Photo::previewKey($this->album->id, $candidate->id, 'web', str_repeat('c', 16), 'jpg'), 100);
            $this->assertFalse($this->transitions->addPreview($candidate, $stored));
            $this->assertSame(0, Preview::query()->where('photo_id', $candidate->id)->where('variant', 'web')->count());
        }
    }

    public function test_verify_upload_ignores_deleted_and_stale_uploading_photos_and_logs_exact_missing_context(): void
    {
        $deleted = $this->transitions->startUpload($this->album, new DeclaredFile('deleted.jpg', 1000), now()->addHour());
        $this->transitions->delete($this->album, [$deleted->id]);
        $this->originals->down = true;
        $this->assertSame(PhotoStatus::Uploading, $this->transitions->verifyUpload($deleted->refresh())->status);
        $this->originals->down = false;

        $staleTarget = $this->transitions->startUpload($this->album, new DeclaredFile('stale.jpg', 1000), now()->addHour());
        $staleCopy = Photo::query()->findOrFail($staleTarget->id);
        $this->transitions->delete($this->album, [$staleTarget->id]);
        $this->originals->put($staleTarget->original_key, 1000);
        Log::spy();
        $result = $this->transitions->verifyUpload($staleCopy);
        $this->assertSame(PhotoStatus::Uploading, $result->status);
        $this->assertNotNull($result->deleted_at);
        Log::shouldNotHaveReceived('warning');

        $missing = $this->transitions->startUpload($this->album, new DeclaredFile('missing.jpg', 1234), now()->addHour());
        $this->transitions->verifyUpload($missing);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Upload verification failed.', [
                'photo' => $missing->id,
                'problem' => 'missing',
                'bytes_declared' => 1234,
                'bytes_actual' => null,
            ]);
    }

    public function test_verify_upload_accepts_exact_max_file_bytes_and_refuse_foreign_content_logs_photo(): void
    {
        $limit = 2048;
        $this->account->forceFill(['max_file_bytes' => $limit])->save();
        $exact = $this->transitions->startUpload($this->album, new DeclaredFile('exact.jpg', $limit), now()->addHour());
        $this->originals->put($exact->original_key, $limit);

        $verified = $this->transitions->verifyUpload($exact);
        $this->assertSame(PhotoStatus::Processing, $verified->status);
        $this->assertSame($limit, $verified->bytes);

        Log::spy();
        $refused = $this->transitions->startUpload($this->album, new DeclaredFile('foreign.jpg', 500), now()->addHour());
        $this->transitions->refuseForeignContent($refused);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Upload refused: the stored object has other content.', ['photo' => $refused->id]);
    }

    public function test_mark_ready_taken_at_mark_archived_idempotency_and_processing_restore(): void
    {
        $withTakenAt = $this->accepted('taken.jpg');
        $readyTaken = $this->transitions->markReady($withTakenAt, new ProcessingResult(
            '1c291ca3',
            str_repeat('a', 64),
            100,
            100,
            '#112233',
            [],
            '2025-06-01 12:30:00',
        ));
        $this->assertSame('2025-06-01 12:30:00', $readyTaken->taken_at?->format('Y-m-d H:i:s'));

        $withoutTakenAt = $this->accepted('notaken.jpg');
        $readyNoTaken = $this->transitions->markReady($withoutTakenAt, new ProcessingResult(
            '1c291ca3',
            str_repeat('b', 64),
            100,
            100,
            '#112233',
            [],
            null,
        ));
        $this->assertNull($readyNoTaken->taken_at);

        $firstArchived = $this->transitions->markArchived($readyTaken, str_repeat('a', 64))->archived_at;
        $this->assertNotNull($firstArchived);
        $this->travel(5)->minutes();
        $secondArchived = $this->transitions->markArchived($readyTaken->refresh(), str_repeat('a', 64))->archived_at;
        $this->assertEquals($firstArchived, $secondArchived);

        $processing = $this->accepted('restore-proc.jpg');
        $this->transitions->delete($this->album, [$processing->id]);
        $this->assertSame(1, $this->transitions->restore($this->album, [$processing->id]));
        $this->assertNull($processing->refresh()->deleted_at);
    }

    public function test_reject_fail_processing_logs_and_restore_with_album_counts_uploading_quota_and_delete_timestamp(): void
    {
        Log::spy();
        $toReject = $this->accepted('rej.jpg');
        $this->transitions->reject($toReject, 'bad-format');
        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Photo rejected.', [
                'photo' => $toReject->id,
                'original_key' => $toReject->original_key,
                'reason' => 'bad-format',
            ]);

        $toFail = $this->accepted('fail.jpg');
        $this->transitions->failProcessing($toFail, 'oom');
        Log::shouldHaveReceived('error')
            ->once()
            ->with('Photo processing failed.', [
                'photo' => $toFail->id,
                'original_key' => $toFail->original_key,
                'reason' => 'oom',
            ]);

        $this->account->forceFill(['quota_bytes' => 1000])->save();
        $this->accepted('stored.jpg', str_repeat('x', 600));
        $this->transitions->startUpload($this->album, new DeclaredFile('uploading.jpg', 500), now()->addHour());

        $past = Carbon::now()->subHour();
        $this->transitions->deleteWithAlbum($this->album, $past);
        $this->assertSame(
            $past->timestamp,
            Photo::query()->where('album_id', $this->album->id)->firstOrFail()->deleted_at?->timestamp,
        );

        $this->expectException(QuotaExceeded::class);
        $this->transitions->restoreWithAlbum($this->album, $past);
    }
}
