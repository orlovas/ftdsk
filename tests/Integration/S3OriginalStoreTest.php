<?php

namespace Tests\Integration;

use App\Enums\ZipVariant;
use App\Models\Album;
use App\Models\Invoice;
use App\Storage\InvoiceKey;
use App\Storage\OriginalStoreUnavailable;
use App\Storage\S3OriginalStore;
use App\Storage\ZipKey;
use Aws\S3\S3Client;
use Generator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

/**
 * Tikra S3 suderinama saugykla – konteineris „s3“ iš compose.yaml.
 * Paleidžiama ten, kur jis yra: „make test“ ir CI darbe „stack“.
 */
class S3OriginalStoreTest extends TestCase
{
    private S3OriginalStore $store;

    private string $endpoint;

    protected function setUp(): void
    {
        parent::setUp();

        $config = config('ftdsk.originals');
        $this->endpoint = (string) $config['endpoint'];

        // Testas dirba konteinerio viduje, todėl ir nuoroda pasirašoma vidiniu adresu.
        // Atskiras kibiras, kad testų objektai nesimaišytų su vietiniais albumais.
        $this->store = new S3OriginalStore(['public_endpoint' => null, 'bucket' => 'ftdsk-originals-test'] + $config);
        $this->store->ensureBucketExists();
    }

    public function test_a_browser_can_put_an_object_with_the_signed_url_and_the_server_sees_its_size(): void
    {
        $key = 'o/test/'.Str::ulid();
        $body = random_bytes(300_000);

        $this->assertNull($this->store->size($key));

        $url = $this->store->uploadUrl($key, 300_000, now()->addMinutes(5));

        $this->assertStringStartsWith($this->endpoint.'/ftdsk-originals-test/'.$key.'?', $url);

        $response = Http::withBody($body, 'image/jpeg')->put($url);

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(300_000, $this->store->size($key));
    }

    public function test_an_invoice_pdf_is_stored_under_its_own_area_and_read_back_unchanged(): void
    {
        $invoice = (new Invoice)->forceFill(['id' => (string) Str::ulid()]);
        $key = new InvoiceKey($invoice);
        $file = tempnam(sys_get_temp_dir(), 'invoice');
        file_put_contents($file, '%PDF-test');

        $this->store->writeInvoice($key, $file);

        $this->assertSame('i/'.$invoice->id.'.pdf', $key->value);
        $this->assertSame('%PDF-test', stream_get_contents($this->store->read($key->value)));
        unlink($file);
    }

    public function test_the_upload_url_signs_the_declared_size_and_not_the_content_type(): void
    {
        $url = $this->store->uploadUrl('o/test/'.Str::ulid(), 1234, now()->addMinutes(5));

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        // Be PutSignature SDK pasirašytų tik „host“ ir dydis nebūtų saugomas niekaip.
        $this->assertSame('content-length;host', $query['X-Amz-SignedHeaders']);
    }

    public function test_an_object_of_exactly_the_declared_size_is_accepted(): void
    {
        $key = 'o/test/'.Str::ulid();
        $body = random_bytes(300_000);

        $response = Http::withBody($body, 'image/jpeg')->put($this->store->uploadUrl($key, 300_000, now()->addMinutes(5)));

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(300_000, $this->store->size($key));
    }

    public function test_a_conditional_url_never_overwrites_and_the_bucket_allows_the_header(): void
    {
        $store = new S3OriginalStore(['public_endpoint' => null, 'bucket' => 'ftdsk-originals-test', 'conditional_put' => true] + (array) config('ftdsk.originals'));
        $key = 'o/test/'.Str::ulid();
        $url = $store->uploadUrl($key, 5, now()->addMinutes(5));

        // Naršyklė prieš PUT klausia, ar antraštė leidžiama (CORS).
        $preflight = Http::withHeaders([
            'Origin' => 'http://localhost:8000',
            'Access-Control-Request-Method' => 'PUT',
            'Access-Control-Request-Headers' => 'if-none-match',
        ])->send('OPTIONS', $url);

        $this->assertContains($preflight->status(), [200, 204], $preflight->body());
        $this->assertMatchesRegularExpression('/if-none-match|\*/i', $preflight->header('Access-Control-Allow-Headers'));

        $this->assertSame(200, Http::withHeaders($store->uploadHeaders())->withBody('first', 'image/jpeg')->put($url)->status());
        $repeated = Http::withHeaders($store->uploadHeaders() + ['Origin' => 'http://localhost:8000'])->withBody('other', 'image/jpeg')->put($url);
        $this->assertSame(412, $repeated->status());
        // Be šios antraštės naršyklė vietoj 412 matytų ryšio klaidą.
        $this->assertNotSame('', $repeated->header('Access-Control-Allow-Origin'));
        // Be antraštės pasirašyta nuoroda netinka visai.
        $this->assertSame(403, Http::withBody('other', 'image/jpeg')->put($url)->status());
        $this->assertSame('first', stream_get_contents($store->read($key)));
    }

    public function test_the_content_type_is_not_signed_so_an_empty_one_still_works(): void
    {
        $key = 'o/test/'.Str::ulid();

        // Uppy HEIC failams dažnai siunčia tuščią file.type: parašas dėl to skirtis negali.
        $response = Http::withBody('heic', '')->put($this->store->uploadUrl($key, 4, now()->addMinutes(5)));

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(4, $this->store->size($key));
    }

    public function test_an_object_of_another_size_than_declared_is_refused_and_nothing_is_stored(): void
    {
        $key = 'o/test/'.Str::ulid();
        $url = $this->store->uploadUrl($key, 1000, now()->addMinutes(5));

        // Jei šis testas krenta, saugykla (RustFS) nepatikrina pasirašyto Content-Length: tai rašoma PR ir
        // klausiama Sergej dėl OVH. Testas nekeičiamas, nepraleidžiamas ir netrinamas, kad praeitų (15 ir 34 taisyklės).
        foreach ([random_bytes(2000), random_bytes(999)] as $body) {
            $response = Http::withBody($body, 'image/jpeg')->put($url);

            $this->assertSame(403, $response->status(), $response->body());
            $this->assertNull($this->store->size($key));
        }
    }

    public function test_the_object_can_be_read_back_as_a_stream_byte_for_byte(): void
    {
        $key = 'o/test/'.Str::ulid();
        $body = random_bytes(1_500_000);

        $this->assertSame(200, Http::withBody($body, 'image/jpeg')->put($this->store->uploadUrl($key, 1_500_000, now()->addMinutes(5)))->status());

        $stream = $this->store->read($key);

        $this->assertIsResource($stream);

        $hash = hash_init('sha256');
        $bytes = 0;

        while (! feof($stream)) {
            $chunk = fread($stream, 65536);
            hash_update($hash, $chunk);
            $bytes += strlen($chunk);
        }

        fclose($stream);

        $this->assertSame(1_500_000, $bytes);
        $this->assertSame(hash('sha256', $body), hash_final($hash));
    }

    public function test_reading_a_missing_object_is_a_plain_error_not_an_outage(): void
    {
        try {
            $this->store->read('o/test/'.Str::ulid());
            $this->fail('Reading a missing object must throw.');
        } catch (RuntimeException $e) {
            // 404 pakartojus nepasikeis: tai ne „saugykla neprieinama“ (kitaip nuotrauka dvi valandas „Apdorojama“).
            $this->assertNotInstanceOf(OriginalStoreUnavailable::class, $e);
        }
    }

    public function test_the_url_is_signed_for_one_object_only(): void
    {
        $key = 'o/test/'.Str::ulid();
        $other = 'o/test/'.Str::ulid();
        $url = $this->store->uploadUrl($key, 1, now()->addMinutes(5));

        $response = Http::withBody('x', 'image/jpeg')->put(str_replace($key, $other, $url));

        $this->assertSame(403, $response->status());
        $this->assertNull($this->store->size($other));
    }

    public function test_an_expired_url_is_refused(): void
    {
        $key = 'o/test/'.Str::ulid();
        $url = $this->store->uploadUrl($key, 1, now()->addSeconds(1));

        sleep(2);

        $response = Http::withBody('x', 'image/jpeg')->put($url);

        $this->assertSame(403, $response->status());
        $this->assertNull($this->store->size($key));
    }

    public function test_a_download_url_returns_the_exact_bytes_straight_from_the_bucket(): void
    {
        $key = 'o/test/'.Str::ulid();
        $body = random_bytes(1_500_000);

        $this->assertSame(200, Http::withBody($body, 'image/jpeg')->put($this->store->uploadUrl($key, 1_500_000, now()->addMinutes(5)))->status());

        $response = Http::get($this->store->downloadUrl($key, 'Vestuvių nuotrauka.jpg', 'image/jpeg', now()->addMinutes(5)));

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(hash('sha256', $body), hash('sha256', $response->body()));
    }

    public function test_a_download_url_is_signed_for_one_object_and_expires(): void
    {
        $key = 'o/test/'.Str::ulid();
        $other = 'o/test/'.Str::ulid();

        $this->assertSame(200, Http::withBody('x', 'image/jpeg')->put($this->store->uploadUrl($key, 1, now()->addMinutes(5)))->status());
        $this->assertSame(200, Http::withBody('y', 'image/jpeg')->put($this->store->uploadUrl($other, 1, now()->addMinutes(5)))->status());

        $url = $this->store->downloadUrl($key, 'a.jpg', 'image/jpeg', now()->addSeconds(1));

        $this->assertSame(403, Http::get(str_replace($key, $other, $url))->status());

        sleep(2);

        $this->assertSame(403, Http::get($url)->status());
    }

    public function test_the_download_url_asks_for_the_original_name(): void
    {
        // Pasirašymas vyksta be tinklo, todėl tikrinama, ką nuoroda prašo saugyklos atsakyti. Ar saugykla tai
        // padaro, tikrina žmogus su tikru kibiru (OVH), ne vietinis konteineris.
        $names = [
            'Vestuvių nuotrauka.jpg' => 'attachment; filename="Vestuviu nuotrauka.jpg"; filename*=utf-8\'\'Vestuvi%C5%B3%20nuotrauka.jpg',
            'IMG_0001.HEIC' => 'attachment; filename=IMG_0001.HEIC',
            '50% "Jonas"/Ona.png' => 'attachment; filename="50_ \\"Jonas\\"_Ona.png"; filename*=utf-8\'\'50%25%20%22Jonas%22_Ona.png',
        ];

        foreach ($names as $name => $disposition) {
            $url = $this->store->downloadUrl('o/a/b/c', $name, 'image/jpeg', now()->addMinutes(15));

            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            $this->assertSame($disposition, $query['response-content-disposition'], $name);
        }

        // Vardas be ASCII raidžių nemeta išimties: tikrasis vardas keliauja filename*.
        $url = $this->store->downloadUrl('o/a/b/c', '照片', 'application/octet-stream', now()->addMinutes(15));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('attachment; filename=', $query['response-content-disposition']);
        $this->assertStringEndsWith("filename*=utf-8''%E7%85%A7%E7%89%87", $query['response-content-disposition']);
    }

    public function test_the_download_url_asks_for_the_content_type_it_is_given(): void
    {
        // Kaip ir vardą, tipą tikrina žmogus su tikru kibiru (OVH): čia tik tai, ko nuoroda prašo.
        $url = $this->store->downloadUrl('o/a/b/c', 'IMG_0001.HEIC', 'image/heic', now()->addMinutes(15));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame('image/heic', $query['response-content-type']);
    }

    public function test_an_erased_object_is_gone_and_erasing_again_is_fine(): void
    {
        $key = 'o/test/'.Str::ulid();

        foreach ($this->files(['turinys']) as $file) {
            $this->assertTrue($this->store->restore($key, $file));
        }

        $this->store->erase($key);

        $this->assertNull($this->store->size($key));
        $this->store->erase($key);
    }

    public function test_a_missing_original_is_restored_and_an_existing_one_is_never_overwritten(): void
    {
        $key = 'o/test/'.Str::ulid();
        $body = random_bytes(300_000);

        foreach ($this->files([$body]) as $file) {
            $this->assertTrue($this->store->restore($key, $file));
        }

        foreach ($this->files(['kitas turinys']) as $file) {
            $this->assertFalse($this->store->restore($key, $file));
            // Be HEAD patikros: sąlyginį rašymą turi atmesti pati saugykla.
            $this->assertFalse((new ReflectionMethod($this->store, 'putIfAbsent'))->invoke($this->store, $key, $file));
        }

        $this->assertSame(hash('sha256', $body), hash('sha256', (string) stream_get_contents($this->store->read($key))));
    }

    public function test_only_originals_can_be_restored(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->store->restore('z/test/'.Str::ulid(), __FILE__);
    }

    public function test_a_zip_is_written_in_chunks_and_never_overwritten(): void
    {
        $key = $this->zipKey();
        // Du gabalai: pirmas – mažiausias, kokį S3 priima ne paskutinį.
        $chunks = [random_bytes(5 * 1024 * 1024), random_bytes(100_000)];

        $this->store->writeZip($key, $this->files($chunks));

        $this->assertSame(5 * 1024 * 1024 + 100_000, $this->store->size($key->value));
        $stored = stream_get_contents($this->store->read($key->value));
        $this->assertSame(hash('sha256', implode('', $chunks)), hash('sha256', (string) $stored));

        $this->store->writeZip($key, $this->files(['kitas turinys']));

        $this->assertSame(5 * 1024 * 1024 + 100_000, $this->store->size($key->value));
    }

    public function test_a_zip_that_fails_halfway_leaves_no_object(): void
    {
        $key = $this->zipKey();
        $open = null;
        $chunks = (function () use ($key, &$open) {
            yield from $this->files([random_bytes(5 * 1024 * 1024)]);

            $open = $this->openUploads($key);

            throw new RuntimeException('originalas dingo');
        })();

        $this->assertThrows(fn () => $this->store->writeZip($key, $chunks), RuntimeException::class, 'originalas dingo');
        $this->assertNull($this->store->size($key->value));
        // Iki klaidos įkėlimas buvo atviras (vadinasi, sąrašas jį mato), po jos – atšauktas.
        $this->assertSame([1, 0], [$open, $this->openUploads($key)]);
    }

    public function test_the_url_carries_the_public_address_when_one_is_set(): void
    {
        $store = new S3OriginalStore(['public_endpoint' => 'http://localhost:9000'] + config('ftdsk.originals'));

        $this->assertStringStartsWith('http://localhost:9000/', $store->uploadUrl('o/a/b/c', 1, now()->addMinutes(5)));
    }

    /** Nebaigtų multipart įkėlimų tuo raktu skaičius. Sąsaja to nemoka, todėl klausiama saugyklos tiesiai. */
    private function openUploads(ZipKey $key): int
    {
        $config = config('ftdsk.originals');
        $client = new S3Client([
            'version' => 'latest',
            'region' => $config['region'],
            'endpoint' => $config['endpoint'],
            'use_path_style_endpoint' => $config['path_style'],
            'credentials' => ['key' => $config['key'], 'secret' => $config['secret']],
        ]);
        $listed = $client->listMultipartUploads(['Bucket' => 'ftdsk-originals-test', 'Prefix' => $key->value]);

        return count($listed['Uploads'] ?? []);
    }

    private function zipKey(): ZipKey
    {
        $album = new Album;
        $album->id = strtolower((string) Str::ulid());
        $album->account_id = strtolower((string) Str::ulid());

        return new ZipKey($album, 1, hash('sha256', random_bytes(16)), ZipVariant::Original);
    }

    /**
     * @param  list<string>  $chunks
     * @return Generator<int, string> vieno laikino failo kelias su kiekvienu gabalu iš eilės
     */
    private function files(array $chunks): Generator
    {
        $file = tmpfile();

        foreach ($chunks as $chunk) {
            ftruncate($file, 0);
            rewind($file);
            fwrite($file, $chunk);
            fflush($file);

            yield stream_get_meta_data($file)['uri'];
        }

        fclose($file);
    }
}
