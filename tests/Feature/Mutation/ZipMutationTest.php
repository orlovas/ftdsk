<?php

namespace Tests\Feature\Mutation;

use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Models\Photo;
use App\Storage\ExportKey;
use App\Storage\InvoiceKey;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Storage\PreviewStore;
use App\Storage\PreviewStoreUnavailable;
use App\Storage\ZipKey;
use App\Zip\ArchiveNames;
use App\Zip\ArchiveWriter;
use App\Zip\PlannedFile;
use App\Zip\PlannedPart;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipPartTransitions;
use App\Zip\ZipPlanner;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;
use UnexpectedValueException;
use ZipArchive;

class ZipMutationTest extends TestCase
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

    public function test_planned_part_manifest_hash_format(): void
    {
        $part = new PlannedPart(1, [
            new PlannedFile('p1', 'a.jpg', 'o/1', 100, 'digest1', 'crc1', 1, 1_700_000_000),
            new PlannedFile('p2', 'b.jpg', 'o/2', 200, 'digest2', 'crc2', 2, 1_700_000_001),
        ]);

        $this->assertSame(
            hash('sha256', "a.jpg\0digest1\0"."100\nb.jpg\0digest2\0"."200\n"),
            $part->manifestHash(),
        );
    }

    public function test_zip_part_builder_key_and_size_error_messages_and_planner_limit_message(): void
    {
        $photo = $this->uploaded('a.jpg', 3000);
        $planned = app(ZipPlanner::class)->plan($this->album)[0];
        $row = app(ZipPartTransitions::class)->create($this->album->refresh(), $planned);
        $expectedKey = (new ZipKey($this->album, $row->number, $row->manifest_hash, ZipVariant::Original))->value;

        $row->key = 'z/kitas.zip';
        $row->save();

        try {
            app(ZipPartBuilder::class)->build($row);
            $this->fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            $this->assertSame('Part '.$row->id.' has key z/kitas.zip, expected '.$expectedKey.'.', $e->getMessage());
        }

        $row->key = $expectedKey;
        $row->save();

        $inner = $this->originals;
        $noopWriteStore = new class($inner) implements OriginalStore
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
                return null;
            }

            public function read(string $key)
            {
                return $this->inner->read($key);
            }

            public function restore(string $key, string $file): bool
            {
                return $this->inner->restore($key, $file);
            }

            public function writeZip(ZipKey $key, iterable $chunkFiles): void {}

            public function writeExport(ExportKey $key, string $file): void {}

            public function writeInvoice(InvoiceKey $key, string $file): void {}

            public function erase(string $key): void
            {
                $this->inner->erase($key);
            }
        };
        $this->app->instance(OriginalStore::class, $noopWriteStore);

        try {
            app(ZipPartBuilder::class)->build($row);
            $this->fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            $this->assertSame(sprintf('%s has no bytes, %d were planned.', $expectedKey, $planned->bytes()), $e->getMessage());
        }

        $this->app->instance(OriginalStore::class, $inner);
        $this->originals->put($row->key, $row->bytes - 1);
        try {
            app(ZipPartBuilder::class)->build($row);
            $this->fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            $this->assertSame(sprintf('%s has %d bytes, %d were planned.', $expectedKey, $row->bytes - 1, $planned->bytes()), $e->getMessage());
        }

        config(['ftdsk.zip.max_part_bytes' => 100]);
        try {
            app(ZipPlanner::class)->plan($this->album);
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertSame('Photo '.$photo->id.' does not fit into a ZIP part.', $e->getMessage());
        }
    }

    public function test_archive_writer_exact_chunk_boundary_and_error_messages(): void
    {
        $first = $this->uploaded('a.jpg', 500);
        $this->uploaded('b.jpg', 100);
        $planned = app(ZipPlanner::class)->plan($this->album)[0];

        // Exact output size right after the 1st local file entry: 30 + 4 (UTF-8 flag/extra) + strlen('a.jpg') + 500.
        config(['ftdsk.zip.upload_chunk_bytes' => 30 + 4 + strlen('a.jpg') + 500]);

        $chunks = 0;
        $zipBytes = '';
        foreach (app(ArchiveWriter::class)->chunks($planned) as $path) {
            $chunks++;
            $zipBytes .= (string) file_get_contents($path);
        }
        $this->assertSame(2, $chunks);
        $this->assertSame($planned->bytes(), strlen($zipBytes));

        $file = tmpfile();
        fwrite($file, $zipBytes);
        fflush($file);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(stream_get_meta_data($file)['uri']));
        $this->assertSame(2, $zip->numFiles);
        $zip->close();
        fclose($file);

        // Short original read
        $this->originals->putContents($first->original_key, 'short');
        try {
            iterator_to_array(app(ArchiveWriter::class)->chunks($planned));
            $this->fail('Expected OriginalStoreUnavailable');
        } catch (OriginalStoreUnavailable $e) {
            $this->assertSame('Reading '.$first->original_key.' ended after 5 bytes.', $e->getMessage());
        }

        // Tampered original: Case A (larger body matching stored hash -> catches $bytes !== $file->bytes)
        $body11 = str_repeat('z', 11);
        $this->originals->putContents('o/tamper-a', $body11);
        $partA = new PlannedPart(1, [
            new PlannedFile('p-tamper-a', 'a.jpg', 'o/tamper-a', 10, hash('sha256', $body11), hash('crc32b', $body11), 1, 1_700_000_000),
        ]);
        try {
            iterator_to_array(app(ArchiveWriter::class)->chunks($partA));
            $this->fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            $this->assertSame('The original of photo p-tamper-a is not the one that was accepted.', $e->getMessage());
        }

        // Tampered original: Case B (matching bytes & crc32, wrong sha256)
        $body10 = '0123456789';
        $this->originals->putContents('o/tamper-b', $body10);
        $partB = new PlannedPart(1, [
            new PlannedFile('p-tamper-b', 'b.jpg', 'o/tamper-b', 10, str_repeat('f', 64), hash('crc32b', $body10), 1, 1_700_000_000),
        ]);
        try {
            iterator_to_array(app(ArchiveWriter::class)->chunks($partB));
            $this->fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            $this->assertSame('The original of photo p-tamper-b is not the one that was accepted.', $e->getMessage());
        }

        // Short & tampered web preview
        $webStore = app(PreviewStore::class);
        $webKey = Photo::previewKey($this->album->id, $first->id, 'web', str_repeat('a', 16), 'jpg');
        $webStore->put($webKey, 'short', 'image/jpeg');
        $webShortPart = new PlannedPart(1, [
            new PlannedFile('p-web-1', 'w.jpg', $webKey, 10, str_repeat('a', 16), null, 1, 1_700_000_000),
        ], ZipVariant::Web);
        try {
            iterator_to_array(app(ArchiveWriter::class)->chunks($webShortPart));
            $this->fail('Expected PreviewStoreUnavailable');
        } catch (PreviewStoreUnavailable $e) {
            $this->assertSame('Reading '.$webKey.' ended after 5 bytes.', $e->getMessage());
        }

        $wrongWebBody = '0123456789';
        $webStore->put($webKey, $wrongWebBody, 'image/jpeg');
        $webTamperPart = new PlannedPart(1, [
            new PlannedFile('p-web-2', 'w.jpg', $webKey, 10, str_repeat('0', 16), null, 1, 1_700_000_000),
        ], ZipVariant::Web);
        try {
            iterator_to_array(app(ArchiveWriter::class)->chunks($webTamperPart));
            $this->fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            $this->assertSame('The web size of photo p-web-2 is not the one that was stored.', $e->getMessage());
        }
    }

    public function test_archive_names_edge_cases_and_zip_part_transitions_rebuild_first_seq(): void
    {
        $names = new ArchiveNames;
        $this->assertSame('Dir/Sub/a.jpg', $names->nameFor('Dir/Sub/a.jpg'));
        $this->assertSame('Dir/Sub (2)', $names->nameFor('Dir/Sub'));
        $this->assertSame('Žiedai/a.jpg', $names->nameFor('Žiedai/a.jpg'));
        $this->assertSame('žiedai (2)', $names->nameFor('žiedai'));

        $this->assertSame('Ceremonija/IMG (2).jpg', ArchiveNames::numbered('Ceremonija/IMG.jpg', 2));
        $this->assertSame('IMG (2).jpg', ArchiveNames::numbered('IMG.jpg', 2));
        $this->assertSame('a.jpg', $names->nameFor('a.jpg. '));

        $trimmed = $names->nameFor(str_repeat('a', 199).' bbb');
        $this->assertSame(str_repeat('a', 199), $trimmed);

        $utf8Cut = $names->nameFor('a'.str_repeat('ž', 120));
        $this->assertTrue(mb_check_encoding($utf8Cut, 'UTF-8'));
        $this->assertLessThanOrEqual(200, strlen($utf8Cut));

        $this->assertSame('icon.jpg', $names->nameFor('icon.jpg'));
        $ext15 = str_repeat('a', 15);
        $this->assertSame('photo (2).'.$ext15, ArchiveNames::numbered('photo.'.$ext15, 2));

        // ZipPartTransitions::rebuild updates first_seq
        $this->uploaded('seq1.jpg', 500);
        $this->uploaded('seq2.jpg', 500);
        $initialPlan = app(ZipPlanner::class)->plan($this->album)[0];
        $transitions = app(ZipPartTransitions::class);
        $part = $transitions->create($this->album->refresh(), $initialPlan);
        $transitions->markStale($part);

        $shifted = new PlannedPart(1, [
            new PlannedFile('x', 'x.jpg', 'o/x', 500, $part->manifest_hash, 'crc', 99, 1_700_000_000),
        ]);
        $transitions->rebuild($part, $shifted);

        $part->refresh();
        $this->assertSame(ZipPartState::Building, $part->state);
        $this->assertSame(99, $part->first_seq);
        $this->assertSame(99, $part->last_seq);
    }
}
