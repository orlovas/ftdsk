<?php

namespace Tests\Feature\Mutation;

use App\Models\Photo;
use App\Services\OriginalRestorer;
use App\Services\PhotoArchiver;
use App\Services\RestoreOutcome;
use App\Storage\ArchiveStore;
use App\Storage\ArchiveStoreUnavailable;
use App\Storage\ExportKey;
use App\Storage\InvoiceKey;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Storage\ZipKey;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\Support\FakeArchiveStore;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

class OriginalRestorerAndArchiverMutationTest extends TestCase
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

    public function test_restore_default_dry_run_is_false_and_logs_info_and_error(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);

        Log::spy();
        $outcome = app(OriginalRestorer::class)->restore($photo);
        $this->assertSame(RestoreOutcome::Restored, $outcome);
        $this->assertArrayHasKey($photo->original_key, $this->originals->objects);
        Log::shouldHaveReceived('info')
            ->once()
            ->with('Original written from the second copy.', ['photo' => $photo->id]);

        $this->loseOriginal($photo);
        $this->originals->corruptNextRestore = true;
        $outcome2 = app(OriginalRestorer::class)->restore($photo);
        $this->assertSame(RestoreOutcome::WrittenDiffers, $outcome2);
        Log::shouldHaveReceived('error')
            ->once()
            ->with('Restored original not verified.', Mockery::on(
                fn (array $context): bool => ($context['photo'] ?? null) === $photo->id
                    && ($context['outcome'] ?? null) === 'WrittenDiffers'
                    && is_string($context['error'] ?? null)
                    && $context['error'] !== '',
            ));
    }

    public function test_restore_early_returns_and_trash_term_precedence_and_boundary(): void
    {
        $purged = $this->copied();
        $purged->forceFill(['purged_at' => now()])->save();
        $this->assertSame(RestoreOutcome::PastTrashTerm, app(OriginalRestorer::class)->restore($purged));

        $unchecksummedPastTerm = $this->accepted('no-hash.jpg', random_bytes(100));
        $this->transitions->delete($this->album, [$unchecksummedPastTerm->id]);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();
        $this->assertSame(RestoreOutcome::PastTrashTerm, app(OriginalRestorer::class)->restore($unchecksummedPastTerm->refresh()));

        Carbon::setTestNow('2027-06-15 12:00:00');
        try {
            $boundary = $this->copied('boundary.jpg');
            $this->loseOriginal($boundary);
            $boundary->forceFill(['deleted_at' => Photo::trashTermEnd()])->save();
            $this->assertSame(RestoreOutcome::PastTrashTerm, app(OriginalRestorer::class)->restore($boundary));

            $kept = $this->copied('kept.jpg');
            $this->loseOriginal($kept);
            // Nuotrauka ištrinta vakar, nors albumas – seniau nei prieš 14 dienų: sprendžia photo->deleted_at.
            $this->album->forceFill(['trashed_at' => Photo::trashTermEnd()->subDays(5)])->save();
            $kept->forceFill(['deleted_at' => Carbon::now()->subDay()])->save();
            $this->assertSame(RestoreOutcome::Restored, app(OriginalRestorer::class)->restore($kept));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_already_present_returns_before_touching_archive_and_exact_exceptions(): void
    {
        $present = $this->copied();
        $this->archive->down = true;
        $this->assertSame(RestoreOutcome::AlreadyPresent, app(OriginalRestorer::class)->restore($present));
        $this->archive->down = false;

        $noChecksum = $this->accepted('nocheck.jpg', random_bytes(100));
        try {
            app(OriginalRestorer::class)->restore($noChecksum);
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertSame('Photo '.$noChecksum->id.' has no checksum, nothing to verify a copy against.', $e->getMessage());
        }

        $truncated = $this->copied('trunc.jpg');
        $this->loseOriginal($truncated);
        $this->archive->place($truncated->original_key, 'short');
        try {
            app(OriginalRestorer::class)->restore($truncated);
            $this->fail('Expected ArchiveStoreUnavailable');
        } catch (ArchiveStoreUnavailable $e) {
            $this->assertSame(
                'Reading the copy of '.$truncated->original_key.' ended after 5 of '.$truncated->bytes.' bytes; the same number every time means the copy itself is truncated.',
                $e->getMessage(),
            );
        }

        $raceMissing = $this->copied('race.jpg');
        $this->loseOriginal($raceMissing);
        $inner = $this->originals;
        $store = new class($inner) implements OriginalStore
        {
            public function __construct(private OriginalStore $inner) {}

            public function uploadUrl(string $key, int $bytes, DateTimeInterface $expiresAt): string
            {
                return $this->inner->uploadUrl($key, $bytes, $expiresAt);
            }

            public function uploadHeaders(): array
            {
                return $this->inner->uploadHeaders();
            }

            public function downloadUrl(string $key, string $filename, string $contentType, DateTimeInterface $expiresAt): string
            {
                return $this->inner->downloadUrl($key, $filename, $contentType, $expiresAt);
            }

            public function size(string $key): ?int
            {
                return $this->inner->size($key);
            }

            public function read(string $key)
            {
                return $this->inner->read($key);
            }

            public function restore(string $key, string $file): bool
            {
                return false;
            }

            public function writeZip(ZipKey $key, iterable $chunkFiles): void
            {
                $this->inner->writeZip($key, $chunkFiles);
            }

            public function writeExport(ExportKey $key, string $file): void {}

            public function writeInvoice(InvoiceKey $key, string $file): void {}

            public function erase(string $key): void
            {
                $this->inner->erase($key);
            }
        };
        $this->app->instance(OriginalStore::class, $store);

        try {
            app(OriginalRestorer::class)->restore($raceMissing);
            $this->fail('Expected OriginalStoreUnavailable');
        } catch (OriginalStoreUnavailable $e) {
            $this->assertSame('The object '.$raceMissing->original_key.' is not there.', $e->getMessage());
        }
    }

    public function test_photo_archiver_throws_exact_message_when_only_one_checksum_field_is_null(): void
    {
        $missingSha = $this->ready('sha-null.jpg');
        $missingSha->forceFill(['sha256' => null, 'bytes' => 100])->save();

        try {
            app(PhotoArchiver::class)->archive($missingSha);
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertSame('Photo '.$missingSha->id.' is ready but has no checksum.', $e->getMessage());
        }

        $missingBytes = $this->ready('bytes-null.jpg');
        $missingBytes->forceFill(['sha256' => str_repeat('a', 64), 'bytes' => null])->save();

        try {
            app(PhotoArchiver::class)->archive($missingBytes);
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertSame('Photo '.$missingBytes->id.' is ready but has no checksum.', $e->getMessage());
        }
    }

    private function copied(string $name = 'a.jpg'): Photo
    {
        $photo = $this->uploaded($name, 3000);
        app(PhotoArchiver::class)->archive($photo);

        return $photo->refresh();
    }

    private function loseOriginal(Photo $photo): void
    {
        unset($this->originals->objects[$photo->original_key], $this->originals->contents[$photo->original_key]);
    }
}
