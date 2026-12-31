<?php

namespace Tests\Feature;

use App\Storage\BunnyPreviewStore;
use App\Storage\FolderPreviewStore;
use App\Storage\PreviewStore;
use App\Storage\PreviewStoreUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/**
 * PreviewStore: aplankas vietoje ir testuose, Bunny gamyboje. Tikro Bunny testai neliečia (CLAUDE.md).
 */
class PreviewStoreTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/ftdsk-previews-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root.'/p/*/*/*') ?: [] as $file) {
            unlink($file);
        }

        foreach (glob($this->root.'/p/*/*') ?: [] as $directory) {
            rmdir($directory);
        }

        foreach (glob($this->root.'/p/*') ?: [] as $directory) {
            rmdir($directory);
        }

        foreach ([$this->root.'/p', $this->root] as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }

        parent::tearDown();
    }

    public function test_the_folder_store_writes_the_key_as_a_path_and_leaves_no_temporary_files(): void
    {
        $store = new FolderPreviewStore($this->root);

        $store->put('p/album/photo/thumb-0123456789abcdef.webp', 'thumb-bytes', 'image/webp');

        $this->assertSame('thumb-bytes', file_get_contents($this->root.'/p/album/photo/thumb-0123456789abcdef.webp'));
        $this->assertSame(['thumb-0123456789abcdef.webp'], array_map('basename', glob($this->root.'/p/album/photo/*')));
    }

    public function test_writing_the_same_key_again_is_harmless(): void
    {
        $store = new FolderPreviewStore($this->root);

        $store->put('p/album/photo/view-aaaaaaaaaaaaaaaa.jpg', 'same', 'image/jpeg');
        $store->put('p/album/photo/view-aaaaaaaaaaaaaaaa.jpg', 'same', 'image/jpeg');

        $this->assertSame('same', file_get_contents($this->root.'/p/album/photo/view-aaaaaaaaaaaaaaaa.jpg'));
    }

    public function test_the_bunny_store_puts_the_object_into_the_storage_zone_with_the_access_key(): void
    {
        Http::fake(['storage.bunnycdn.com/*' => Http::response(['HttpCode' => 201, 'Message' => 'File uploaded.'], 201)]);

        $this->bunny()->put('p/album/photo/thumb-0123456789abcdef.webp', 'thumb-bytes', 'image/webp');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === 'https://storage.bunnycdn.com/ftdsk-previews/p/album/photo/thumb-0123456789abcdef.webp'
            && $request->header('AccessKey') === ['secret-key']
            && $request->header('Content-Type') === ['image/webp']
            && $request->body() === 'thumb-bytes');
    }

    public function test_bunny_refusing_the_key_is_a_plain_error_that_a_retry_will_not_fix(): void
    {
        Http::fake(['storage.bunnycdn.com/*' => Http::response(['HttpCode' => 401, 'Message' => 'Unauthorized'], 401)]);

        try {
            $this->bunny()->put('p/album/photo/thumb-0123456789abcdef.webp', 'x', 'image/webp');
            $this->fail('A refused write must throw.');
        } catch (RuntimeException $e) {
            // Ne „neprieinama“: tokia klaida eikvotų bandymus ir per kelias minutes parodytų blogą raktą.
            $this->assertNotInstanceOf(PreviewStoreUnavailable::class, $e);
            $this->assertStringContainsString('HTTP 401', $e->getMessage());
        }
    }

    public function test_bunny_server_errors_and_throttling_are_unavailable(): void
    {
        // Viena imitacija su eile: pakartotinis Http::fake() senų atsakymų nepakeičia.
        Http::fake(['storage.bunnycdn.com/*' => Http::sequence()->push('', 429)->push('', 500)->push('', 503)]);

        foreach ([429, 500, 503] as $status) {
            try {
                $this->bunny()->put('p/album/photo/thumb-0123456789abcdef.webp', 'x', 'image/webp');
                $this->fail("HTTP $status must throw.");
            } catch (PreviewStoreUnavailable $e) {
                $this->assertStringContainsString("HTTP $status", $e->getMessage());
            }
        }
    }

    public function test_a_dropped_connection_to_bunny_is_unavailable(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->expectException(PreviewStoreUnavailable::class);
        $this->expectExceptionMessage('timed out');

        $this->bunny()->put('p/album/photo/thumb-0123456789abcdef.webp', 'x', 'image/webp');
    }

    public function test_the_folder_store_reads_back_what_it_wrote(): void
    {
        $store = new FolderPreviewStore($this->root);
        $store->put('p/album/photo/web-0123456789abcdef.jpg', 'web-bytes', 'image/jpeg');

        $this->assertSame('web-bytes', $store->read('p/album/photo/web-0123456789abcdef.jpg'));
        $this->expectException(PreviewStoreUnavailable::class);
        $store->read('p/album/photo/nera.jpg');
    }

    public function test_the_bunny_store_reads_the_object_from_the_storage_zone_with_the_access_key(): void
    {
        Http::fake(['storage.bunnycdn.com/*' => Http::sequence()->push('web-bytes')->push('', 404)->push('', 503)]);
        $key = 'p/album/photo/web-0123456789abcdef.jpg';

        $this->assertSame('web-bytes', $this->bunny()->read($key));
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === 'https://storage.bunnycdn.com/ftdsk-previews/'.$key
            && $request->header('AccessKey') === ['secret-key']);

        try {
            $this->bunny()->read($key);
            $this->fail('HTTP 404 must throw.');
        } catch (RuntimeException $e) {
            $this->assertNotInstanceOf(PreviewStoreUnavailable::class, $e);
            // fail() irgi RuntimeException: be šios eilutės patikra būtų tuščia.
            $this->assertStringContainsString('HTTP 404', $e->getMessage());
        }

        $this->expectException(PreviewStoreUnavailable::class);
        $this->bunny()->read($key);
    }

    public function test_the_folder_store_gives_a_url_on_the_apps_own_host_and_finds_only_files_inside_the_folder(): void
    {
        $store = new FolderPreviewStore($this->root);
        $store->put('p/album/photo/thumb-0123456789abcdef.webp', 'x', 'image/webp');
        $outside = dirname($this->root).'/'.basename($this->root).'-outside.txt';
        file_put_contents($outside, 'secret');

        try {
            $this->assertSame(url('_previews/p/album/photo/thumb-0123456789abcdef.webp'), $store->url('p/album/photo/thumb-0123456789abcdef.webp'));
            $this->assertNotNull($store->pathOf('p/album/photo/thumb-0123456789abcdef.webp'));
            $this->assertNull($store->pathOf('p/album/photo/nera.webp'));
            $this->assertNull($store->pathOf('p/album'));
            $this->assertNull($store->pathOf('p/../../'.basename($outside)));
            $this->assertNull($store->pathOf("p/album/photo/thumb-0123456789abcdef.webp\0.jpg"));
        } finally {
            unlink($outside);
        }
    }

    public function test_the_bunny_store_gives_a_url_on_the_pull_zone_and_refuses_to_guess_without_one(): void
    {
        $this->assertSame(
            'https://ftdsk.b-cdn.net/p/album/photo/view-aaaaaaaaaaaaaaaa.jpg',
            $this->bunny('https://ftdsk.b-cdn.net/')->url('p/album/photo/view-aaaaaaaaaaaaaaaa.jpg'),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('BUNNY_PUBLIC_URL');

        $this->bunny(null)->url('p/album/photo/view-aaaaaaaaaaaaaaaa.jpg');
    }

    public function test_with_a_token_key_the_address_is_signed_the_way_bunny_checks_it(): void
    {
        $this->travelTo('2027-01-01 15:30:00');

        // Etalonas – BunnyWay/BunnyCDN.TokenAuthentication, php/url_signing.php: sign_bcdn_url(adresas, raktas, expires_at: 1798934400).
        $this->assertSame('https://ftdsk.b-cdn.net/p/album/photo/view-aaaaaaaaaaaaaaaa.jpg?token=HS256-YAQKloxf963G48vXJ_IPsOWOkaNqWhPYY1iaXGxXZJ8&expires=1798934400', $this->bunny('https://ftdsk.b-cdn.net/', 'bunny-token-key')->url('p/album/photo/view-aaaaaaaaaaaaaaaa.jpg'));
    }

    public function test_a_signed_address_stays_the_same_all_day_and_lives_at_least_a_day(): void
    {
        $store = $this->bunny('https://ftdsk.b-cdn.net', 'bunny-token-key');
        $key = 'p/album/photo/view-aaaaaaaaaaaaaaaa.jpg';

        $this->travelTo('2027-01-01 00:00:00');
        $morning = $store->url($key);
        $this->travelTo('2027-01-01 23:59:59');
        $this->assertSame($morning, $store->url($key));
        parse_str((string) parse_url($morning, PHP_URL_QUERY), $query);
        $this->assertGreaterThanOrEqual(86400, (int) $query['expires'] - now()->getTimestamp());

        $this->travelTo('2027-01-02 00:00:00');
        $this->assertNotSame($morning, $store->url($key));
    }

    public function test_every_file_has_its_own_signature(): void
    {
        $store = $this->bunny('https://ftdsk.b-cdn.net', 'bunny-token-key');
        $token = fn (string $key): string => explode('?', $store->url($key))[1];

        $this->assertNotSame($token('p/album/photo/share-locked-lt-aaaaaaaaaaaaaaaa.jpg'), $token('p/album/photo/view-aaaaaaaaaaaaaaaa.jpg'));
    }

    public function test_the_configured_driver_decides_which_store_is_used(): void
    {
        config(['ftdsk.previews.driver' => 'folder']);
        $this->assertInstanceOf(FolderPreviewStore::class, app(PreviewStore::class));

        config(['ftdsk.previews.driver' => 'bunny', 'ftdsk.previews.bunny.zone' => 'zone', 'ftdsk.previews.bunny.access_key' => 'key']);
        $this->assertInstanceOf(BunnyPreviewStore::class, app(PreviewStore::class));

        config(['ftdsk.previews.driver' => 'ftp']);
        $this->expectException(InvalidArgumentException::class);
        app(PreviewStore::class);
    }

    private function bunny(?string $publicUrl = null, ?string $tokenKey = null): BunnyPreviewStore
    {
        return new BunnyPreviewStore([
            'storage_host' => 'storage.bunnycdn.com',
            'zone' => 'ftdsk-previews',
            'access_key' => 'secret-key',
            'public_url' => $publicUrl,
            'token_key' => $tokenKey,
            'link_days' => 2,
            'timeout_seconds' => 5,
        ]);
    }
}
