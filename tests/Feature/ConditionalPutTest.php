<?php

namespace Tests\Feature;

use App\Services\AlbumCreator;
use App\Storage\S3OriginalStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * S1b: įkėlimo nuoroda su „If-None-Match: *“. Parašas skaičiuojamas be saugyklos; 412 tikrina S3OriginalStoreTest.
 */
class ConditionalPutTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_headers_come_with_every_url_not_with_the_page(): void
    {
        $device = $this->signIn();
        $album = app(AlbumCreator::class)->createDraft($this->accountOf($device), 'Vestuvės');
        $this->originals->uploadHeaders = ['If-None-Match' => '*'];

        $this->asDevice($device)
            ->postJson(route('app.albums.uploads.open', ['album' => $album->id]), ['files' => [['name' => 'a.jpg', 'size' => 10]]])
            ->assertOk()
            ->assertJsonPath('files.0.headers', ['If-None-Match' => '*']);
    }

    public function test_the_header_is_signed_only_when_switched_on(): void
    {
        [$on, $off] = [$this->store(true), $this->store(false)];

        $this->assertSame(['If-None-Match' => '*'], $on->uploadHeaders());
        $this->assertStringContainsString('if-none-match', $this->signedHeaders($on));
        $this->assertSame([], $off->uploadHeaders());
        $this->assertStringNotContainsString('if-none-match', $this->signedHeaders($off));
    }

    private function store(bool $conditional): S3OriginalStore
    {
        return new S3OriginalStore([
            'endpoint' => 'https://s3.test', 'public_endpoint' => null, 'region' => 'waw', 'bucket' => 'b',
            'key' => 'k', 'secret' => 's', 'path_style' => true, 'conditional_put' => $conditional,
        ]);
    }

    private function signedHeaders(S3OriginalStore $store): string
    {
        parse_str((string) parse_url($store->uploadUrl('o/a/b/c', 5, now()->addMinutes(5)), PHP_URL_QUERY), $query);

        return (string) $query['X-Amz-SignedHeaders'];
    }
}
