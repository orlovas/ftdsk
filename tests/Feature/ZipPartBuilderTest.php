<?php

namespace Tests\Feature;

use App\Enums\ZipPartState;
use App\Models\Photo;
use App\Models\ZipPart;
use App\Storage\OriginalStoreUnavailable;
use App\Storage\ZipKey;
use App\Zip\ArchiveWriter;
use App\Zip\PlannedPart;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;
use UnexpectedValueException;
use ZipArchive;

/**
 * B-02, PR 5 (5b): dalies archyvas ir jo kelias į saugyklą. Saugykla atmintyje, ZIP tikras.
 */
class ZipPartBuilderTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        // Mažas gabalas: kiekvienas failas keliauja atskirai, kaip didelėje dalyje.
        config(['ftdsk.zip.upload_chunk_bytes' => 1000]);
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_a_part_becomes_a_stored_zip_with_the_original_bytes(): void
    {
        $first = $this->uploaded('Ceremonija/Žiedai.jpg', 3000);
        $second = $this->uploaded('b.jpg', 2000);
        [$row, $planned] = $this->part();

        app(ZipPartBuilder::class)->build($row);

        $this->assertSame(ZipPartState::Ready, $row->refresh()->state);
        $zip = $this->originals->contents[$row->key];
        $this->assertSame($planned->bytes(), strlen($zip));
        $this->assertSame($row->bytes, strlen($zip));
        $this->assertSame(3, $this->originals->zipChunks);
        // Pirmo failo antraštė: 3-as bitas (data descriptor) nenustatytas, suspaudimo būdas – 0 (STORE).
        $header = unpack('vflags/vmethod', $zip, 6);
        $this->assertSame([0, 0], [$header['flags'] & 0x08, $header['method']]);
        $this->assertSame(
            ['Ceremonija/Žiedai.jpg' => $first->sha256, 'b.jpg' => $second->sha256],
            $this->unzipped($zip),
        );
    }

    public function test_the_file_time_in_the_archive_is_the_upload_time_not_the_build_time(): void
    {
        $photo = $this->uploaded('a.jpg', 3000);
        $photo->forceFill(['created_at' => '2020-05-17 10:20:30'])->save();

        // DOS laikas: baitai 10-13 pirmos antraštės.
        $this->assertSame(
            ['time' => (10 << 11) | (20 << 5) | 15, 'date' => (40 << 9) | (5 << 5) | 17],
            unpack('vtime/vdate', $this->archive($this->part()[1]), 10),
        );

        // Ankstesnio nei 1980 m. laiko ZIP neturi.
        $photo->forceFill(['created_at' => '1975-03-04 05:06:07'])->save();

        $this->assertSame(['time' => 0, 'date' => (1 << 5) | 1], unpack('vtime/vdate', $this->archive(app(ZipPlanner::class)->plan($this->album)[0]), 10));
    }

    public function test_an_original_that_changed_leaves_no_object(): void
    {
        $this->uploaded('a.jpg', 3000);
        $photo = $this->uploaded('b.jpg', 2000);
        [$row] = $this->part();
        $this->originals->putContents($photo->original_key, random_bytes(2000));

        $this->assertThrows(fn () => app(ZipPartBuilder::class)->build($row), UnexpectedValueException::class);
        $this->assertArrayNotHasKey($row->key, $this->originals->objects);
        $this->assertSame(ZipPartState::Building, $row->refresh()->state);
    }

    public function test_an_object_that_is_already_there_is_not_built_or_written_again(): void
    {
        $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();
        $this->originals->put($row->key, $row->bytes);

        app(ZipPartBuilder::class)->build($row);

        $this->assertSame(0, $this->originals->zipChunks);
        $this->assertSame(ZipPartState::Ready, $row->refresh()->state);
    }

    public function test_a_part_that_no_longer_matches_the_album_becomes_stale(): void
    {
        $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();
        $this->uploaded('b.jpg', 2000);

        app(ZipPartBuilder::class)->build($row);

        $this->assertSame(ZipPartState::Stale, $row->refresh()->state);
        $this->assertArrayNotHasKey($row->key, $this->originals->objects);
    }

    public function test_a_part_from_before_a_revocation_is_not_built(): void
    {
        $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();
        $this->album->forceFill(['epoch' => $row->epoch + 1])->save();

        app(ZipPartBuilder::class)->build($row);

        $this->assertSame(ZipPartState::Building, $row->refresh()->state);
        $this->assertArrayNotHasKey($row->key, $this->originals->objects);
    }

    public function test_a_trashed_album_is_not_built(): void
    {
        $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();
        $this->album->forceFill(['trashed_at' => now()])->save();

        app(ZipPartBuilder::class)->build($row);

        $this->assertSame(ZipPartState::Building, $row->refresh()->state);
        $this->assertArrayNotHasKey($row->key, $this->originals->objects);
    }

    public function test_an_original_that_arrives_short_is_a_storage_failure(): void
    {
        $photo = $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();
        $this->originals->putContents($photo->original_key, random_bytes(2999));

        $this->assertThrows(fn () => app(ZipPartBuilder::class)->build($row), OriginalStoreUnavailable::class);
        $this->assertArrayNotHasKey($row->key, $this->originals->objects);
    }

    public function test_an_unpublished_album_or_a_part_that_is_not_building_is_left_alone(): void
    {
        $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();

        $this->album->forceFill(['published_at' => null])->save();
        app(ZipPartBuilder::class)->build($row);
        $this->assertSame(ZipPartState::Building, $row->refresh()->state);

        $this->album->forceFill(['published_at' => now()])->save();
        ZipPart::query()->whereKey($row->id)->update(['state' => ZipPartState::Stale]);
        app(ZipPartBuilder::class)->build($row);
        $this->assertSame(ZipPartState::Stale, $row->refresh()->state);

        $this->assertArrayNotHasKey($row->key, $this->originals->objects);
    }

    public function test_a_part_deleted_while_it_was_built_stays_deleted(): void
    {
        $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();
        $this->originals->beforeZipStored = fn () => ZipPart::query()->whereKey($row->id)->update(['state' => ZipPartState::Deleted]);

        app(ZipPartBuilder::class)->build($row);

        $this->assertSame(ZipPartState::Deleted, $row->refresh()->state);
    }

    public function test_a_stored_object_of_another_size_is_not_ready(): void
    {
        $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();
        $this->originals->put($row->key, $row->bytes - 1);

        $this->assertThrows(fn () => app(ZipPartBuilder::class)->build($row), UnexpectedValueException::class);
        $this->assertSame(ZipPartState::Building, $row->refresh()->state);
    }

    public function test_a_row_with_another_key_is_not_built(): void
    {
        $this->uploaded('a.jpg', 3000);
        [$row] = $this->part();
        $row->key = 'z/kitas.zip';
        $row->save();

        $this->assertThrows(fn () => app(ZipPartBuilder::class)->build($row), UnexpectedValueException::class);
        $this->assertSame(0, $this->originals->zipChunks);
    }

    private function uploaded(string $name, int $bytes): Photo
    {
        return $this->processed($this->accepted($name, random_bytes($bytes)));
    }

    /**
     * Pirmoji albumo dalis ir jos „building“ eilutė.
     *
     * @return array{ZipPart, PlannedPart}
     */
    private function part(): array
    {
        $planned = app(ZipPlanner::class)->plan($this->album)[0];

        $row = new ZipPart;
        $row->album_id = $this->album->id;
        $row->number = $planned->number;
        $row->manifest_hash = $planned->manifestHash();
        $row->key = (new ZipKey($this->album, $planned->number, $planned->manifestHash()))->value;
        $row->bytes = $planned->bytes();
        $row->files = count($planned->files);
        $row->first_seq = $planned->firstSeq();
        $row->last_seq = $planned->lastSeq();
        $row->epoch = (int) $this->album->refresh()->epoch;
        $row->state = ZipPartState::Building;
        $row->save();

        return [$row, $planned];
    }

    private function archive(PlannedPart $planned): string
    {
        $bytes = '';

        foreach (app(ArchiveWriter::class)->chunks($planned) as $path) {
            $bytes .= file_get_contents($path);
        }

        return $bytes;
    }

    /**
     * @return array<string, string> vardas => turinio SHA-256
     */
    private function unzipped(string $bytes): array
    {
        $file = tmpfile();
        fwrite($file, $bytes);
        fflush($file);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(stream_get_meta_data($file)['uri']));

        $contents = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $contents[(string) $zip->getNameIndex($index)] = hash('sha256', (string) $zip->getFromIndex($index));
        }

        $zip->close();
        fclose($file);

        return $contents;
    }
}
