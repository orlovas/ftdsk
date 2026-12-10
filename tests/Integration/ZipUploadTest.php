<?php

namespace Tests\Integration;

use App\Enums\ZipVariant;
use App\Models\Album;
use App\Storage\OriginalCopy;
use App\Storage\PreviewStore;
use App\Storage\S3OriginalStore;
use App\Storage\ZipKey;
use App\Zip\ArchiveWriter;
use App\Zip\PlannedFile;
use App\Zip\PlannedPart;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * B-02, PR 5 (5b-2): tikras archyvas tikru multipart į tikrą S3 protokolą (RustFS). Gabalai – tas pats laikinas
 * failas, perrašomas: čia tikrinama, kad SDK kiekvieną kartą išsiunčia naują jo turinį.
 */
class ZipUploadTest extends TestCase
{
    public function test_an_archive_built_in_chunks_arrives_whole(): void
    {
        $store = new S3OriginalStore(['public_endpoint' => null, 'bucket' => 'ftdsk-originals-test'] + config('ftdsk.originals'));
        $store->ensureBucketExists();
        config(['ftdsk.zip.upload_chunk_bytes' => 5 * 1024 * 1024]);

        $files = [];

        foreach (['a.jpg' => 5 * 1024 * 1024, 'b.jpg' => 6 * 1024 * 1024] as $name => $bytes) {
            $body = random_bytes($bytes);
            $key = 'o/test/'.Str::ulid();
            $this->assertSame(200, Http::withBody($body, 'image/jpeg')->put($store->uploadUrl($key, $bytes, now()->addMinutes(5)))->status());
            $files[] = new PlannedFile($name, $name, $key, $bytes, hash('sha256', $body), hash('crc32b', $body), count($files) + 1, time());
        }

        $album = new Album;
        $album->id = strtolower((string) Str::ulid());
        $album->account_id = strtolower((string) Str::ulid());
        $part = new PlannedPart(1, $files);
        $key = new ZipKey($album, 1, $part->manifestHash(), ZipVariant::Original);

        $store->writeZip($key, (new ArchiveWriter(new OriginalCopy($store), app(PreviewStore::class)))->chunks($part));

        $this->assertSame($part->bytes(), $store->size($key->value));

        $local = tmpfile();
        stream_copy_to_stream($store->read($key->value), $local);
        fflush($local);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(stream_get_meta_data($local)['uri']));

        foreach ($files as $file) {
            $this->assertSame($file->digest, hash('sha256', (string) $zip->getFromName($file->name)));
        }

        $zip->close();
        fclose($local);
    }
}
