<?php

/*
 * Q-027: ar atmintis nepriklauso nuo ZIP dalies dydžio. Ne testas: paleidžia žmogus.
 *
 *   docker compose exec app php tests/Measure/zip-memory.php
 *
 * Sudaro tikrą ~3,5 GB dalį iš vieno didžiausio leidžiamo originalo (25 MiB), pakartoto 143 kartus, ir įrašo ją
 * į vietinio „s3“ konteinerio kibirą „ftdsk-originals-test“. Prieš tai – tokia pat 4 failų dalis palyginimui.
 * Objektai ten lieka (apie 3,6 GB vietos Docker tome). Veikia tik APP_ENV=local.
 */

use App\Enums\ZipVariant;
use App\Models\Album;
use App\Storage\OriginalCopy;
use App\Storage\PreviewStore;
use App\Storage\S3OriginalStore;
use App\Storage\ZipKey;
use App\Zip\ArchiveWriter;
use App\Zip\PlannedFile;
use App\Zip\PlannedPart;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local')) {
    fwrite(STDERR, "Tik vietinėje aplinkoje.\n");
    exit(1);
}

$store = new S3OriginalStore(['public_endpoint' => null, 'bucket' => 'ftdsk-originals-test'] + config('ftdsk.originals'));
$store->ensureBucketExists();

$body = random_bytes((int) config('ftdsk.upload.max_file_bytes'));
[$bytes, $sha256, $crc32] = [strlen($body), hash('sha256', $body), hash('crc32b', $body)];
$source = 'o/measure/'.Str::ulid();
Http::withBody($body, 'image/jpeg')->put($store->uploadUrl($source, $bytes, now()->addMinutes(5)))->throw();
unset($body);
// Pikas skaičiuojamas be paties šio scenarijaus 25 MiB buferio (VmHWM jį vis dar mato).
memory_reset_peak_usage();

$album = new Album;
$album->id = strtolower((string) Str::ulid());
$album->account_id = 'measure';

$writer = new ArchiveWriter(new OriginalCopy($store), app(PreviewStore::class));

// Atminties pikas tik auga, todėl pirma maža dalis, paskui didelė: skaičiai turi sutapti.
foreach ([4, 143] as $count) {
    $files = [];

    for ($number = 1; $number <= $count; $number++) {
        $files[] = new PlannedFile('measure', $number.'.jpg', $source, $bytes, $sha256, $crc32, $number, time());
    }

    $part = new PlannedPart(1, $files);
    $key = new ZipKey($album, 1, $part->manifestHash(), ZipVariant::Original);
    $started = time();

    $store->writeZip($key, $writer->chunks($part));

    preg_match('/VmHWM:\s+(\d+) kB/', (string) file_get_contents('/proc/self/status'), $resident);

    printf(
        "%d failų, %d baitų (saugykloje %d): %d s, PHP pikas %.0f MiB, proceso pikas (VmHWM) %.0f MiB\n",
        $count,
        $part->bytes(),
        (int) $store->size($key->value),
        time() - $started,
        memory_get_peak_usage(true) / 1048576,
        (int) ($resident[1] ?? 0) / 1024,
    );
}
