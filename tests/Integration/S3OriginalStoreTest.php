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

    public function test_the_url_carries_the_public_address_when_one_is_set(): void
    {
        $store = new S3OriginalStore(['public_endpoint' => 'http://localhost:9000'] + config('ftdsk.originals'));

        $this->assertStringStartsWith('http://localhost:9000/', $store->uploadUrl('o/a/b/c', now()->addMinutes(5)));
    }
}
