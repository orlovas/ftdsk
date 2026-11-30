<?php

namespace Tests\Integration;

use App\Storage\OriginalStoreUnavailable;
use App\Storage\S3OriginalStore;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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

        $url = $this->store->uploadUrl($key, now()->addMinutes(5));

        $this->assertStringStartsWith($this->endpoint.'/ftdsk-originals-test/'.$key.'?', $url);

        $response = Http::withBody($body, 'image/jpeg')->put($url);

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(300_000, $this->store->size($key));
    }

    public function test_the_object_can_be_read_back_as_a_stream_byte_for_byte(): void
    {
        $key = 'o/test/'.Str::ulid();
        $body = random_bytes(1_500_000);

        $this->assertSame(200, Http::withBody($body, 'image/jpeg')->put($this->store->uploadUrl($key, now()->addMinutes(5)))->status());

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
        $url = $this->store->uploadUrl($key, now()->addMinutes(5));

        $response = Http::withBody('x', 'image/jpeg')->put(str_replace($key, $other, $url));

        $this->assertSame(403, $response->status());
        $this->assertNull($this->store->size($other));
    }

    public function test_an_expired_url_is_refused(): void
    {
        $key = 'o/test/'.Str::ulid();
        $url = $this->store->uploadUrl($key, now()->addSeconds(1));

        sleep(2);

        $response = Http::withBody('x', 'image/jpeg')->put($url);

        $this->assertSame(403, $response->status());
        $this->assertNull($this->store->size($key));
    }

    public function test_a_download_url_returns_the_exact_bytes_straight_from_the_bucket(): void
    {
        $key = 'o/test/'.Str::ulid();
        $body = random_bytes(1_500_000);

        $this->assertSame(200, Http::withBody($body, 'image/jpeg')->put($this->store->uploadUrl($key, now()->addMinutes(5)))->status());

        $response = Http::get($this->store->downloadUrl($key, 'Vestuvių nuotrauka.jpg', 'image/jpeg', now()->addMinutes(5)));

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(hash('sha256', $body), hash('sha256', $response->body()));
    }

    public function test_a_download_url_is_signed_for_one_object_and_expires(): void
    {
        $key = 'o/test/'.Str::ulid();
        $other = 'o/test/'.Str::ulid();

        $this->assertSame(200, Http::withBody('x', 'image/jpeg')->put($this->store->uploadUrl($key, now()->addMinutes(5)))->status());
        $this->assertSame(200, Http::withBody('y', 'image/jpeg')->put($this->store->uploadUrl($other, now()->addMinutes(5)))->status());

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

    public function test_the_url_carries_the_public_address_when_one_is_set(): void
    {
        $store = new S3OriginalStore(['public_endpoint' => 'http://localhost:9000'] + config('ftdsk.originals'));

        $this->assertStringStartsWith('http://localhost:9000/', $store->uploadUrl('o/a/b/c', now()->addMinutes(5)));
    }
}
