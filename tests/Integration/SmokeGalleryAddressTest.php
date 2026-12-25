<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * ftdsk:smoke nuo pradžios iki galo su dviem domenais: galeriją ir jos failus tikrina tuo adresu, kurį gauna klientas.
 * Čia, o ne Feature, nes komanda pati sukuria nuotraukas tikru libvips. Atsakymus duoda Http::fake.
 */
class SmokeGalleryAddressTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        config(['app.url' => 'https://ftdsk.com', 'ftdsk.subdomains.root' => 'ftd.sk']);
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    /** @return array<string, array{bool, array<string, string>, string}> */
    public static function smokeAddresses(): array
    {
        return [
            'subdomain' => [true, [], 'https://smoke-\d{12}\.ftd\.sk'],
            'path, other --url' => [false, ['--url' => 'http://localhost:8000'], 'http://localhost:8000/smoke-\d{12}'],
        ];
    }

    /** @param array<string, string> $options */
    #[DataProvider('smokeAddresses')]
    public function test_the_smoke_check_opens_the_gallery_and_its_files_at_the_address_it_shares(bool $links, array $options, string $gallery): void
    {
        config(['ftdsk.subdomains.links' => $links]);
        $this->album->forceFill(['published_at' => now()])->save();

        foreach (['a', 'b', 'c'] as $name) {
            $this->ready('smoke-'.$name.'.jpg');
        }

        $gallery = '~^'.$gallery.'/'.$this->album->slug;
        $origin = $links ? '~^https://smoke-\d{12}\.ftd\.sk' : '~^http://localhost:8000';
        $uploaded = [];
        Http::fake(function (Request $request) use (&$uploaded) {
            $url = $request->url();

            if ($request->method() === 'PUT') {
                $uploaded[] = $request->body();
            }

            return match (true) {
                str_ends_with($url, '/app/albums/new'), str_contains($url, '/invite/') => Http::response('<input name="_token" value="t">'),
                str_ends_with($url, '/app/albums') => Http::response(['id' => $this->album->id]),
                str_ends_with($url, '/uploads') => Http::response(['files' => array_fill(0, 3, ['photo' => 'x', 'url' => 'https://bucket.test/o'])]),
                str_ends_with($url, '/uploaded') => Http::response(['stored' => true]),
                str_ends_with($url, '/_previews/a.jpg') => Http::response('jpg', 200, ['Content-Type' => 'image/jpeg']),
                str_ends_with($url, '/download') => Http::response($uploaded[0] ?? ''),
                str_ends_with($url, '/'.$this->album->slug) => Http::response('<img class="x" src="/_previews/a.jpg">'),
                default => Http::response('ok'),
            };
        });

        $this->artisan('ftdsk:smoke', $options)->assertExitCode(0);

        foreach ([$gallery.'\z~', $origin.'/_previews/a\.jpg\z~', $gallery.'/\w{26}/download\z~'] as $expected) {
            Http::assertSent(fn (Request $request): bool => preg_match($expected, $request->url()) === 1);
        }
    }
}
