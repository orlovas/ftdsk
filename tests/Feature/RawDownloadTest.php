<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\Plan;
use App\Models\RawFile;
use App\Services\RawTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * RAW atsisiuntimas (D-371, D-374, Q-104): fotografas – viską, ką įkėlė; svečias – tik kai įjungta galerijai su
 * nuolatiniu slaptažodžiu ir jis įvestas. Baitai per programą neina (4 invariantas): išduodama pasirašyta nuoroda.
 */
class RawDownloadTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->account->forceFill(['plan' => Plan::Plus])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_the_photographer_gets_the_list_and_a_link_per_file(): void
    {
        $ready = $this->raw('100CANON/IMG_1.CR3');
        $unverified = $this->raw('IMG_2.CR3', verified: false);
        $deleted = $this->raw('IMG_3.CR3');
        $this->raws()->delete($this->album, [$deleted->id]);
        $this->raws()->startUpload($this->album, 'IMG_4.CR3', 500, now()->addHour());

        $this->asDevice($this->ownerDevice)->getJson(route('app.albums.raw.files', $this->album))->assertOk()
            ->assertExactJson(['files' => [
                ['id' => $ready->id, 'name' => '100CANON/IMG_1.CR3', 'bytes' => 500, 'sha256' => str_repeat('a', 64)],
                ['id' => $unverified->id, 'name' => 'IMG_2.CR3', 'bytes' => 500, 'sha256' => null],
            ]]);

        $response = $this->asDevice($this->ownerDevice)
            ->getJson(route('app.albums.raw.download', [$this->album, $ready->id]))->assertOk();
        $this->assertStringContainsString($ready->original_key.'?name=IMG_1.CR3', (string) $response->json('url'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->asDevice($this->ownerDevice)->getJson(route('app.albums.raw.download', [$this->album, $deleted->id]))->assertNotFound();
        $other = $this->publishedAlbum('Kita');
        $this->asDevice($this->ownerDevice)->getJson(route('app.albums.raw.download', [$other, $ready->id]))->assertNotFound();
    }

    public function test_the_photographer_turns_guest_access_on_and_off_only_with_plus(): void
    {
        $post = fn (string $value) => $this->asDevice($this->ownerDevice)
            ->post(route('app.albums.raw.guests', $this->album), ['raw_for_guests' => $value]);

        $post('1')->assertRedirect(route('app.albums.raw', $this->album));
        $this->assertTrue($this->album->refresh()->raw_for_guests);
        $post('0');
        $this->assertFalse($this->album->refresh()->raw_for_guests);

        $this->account->forceFill(['plan' => Plan::Free])->save();
        $post('1')->assertNotFound();
        $this->assertFalse($this->album->refresh()->raw_for_guests);

        // Išjungti galima ir planui pasibaigus: kitaip pratęsus svečių prieiga įsijungtų pati.
        $this->album->forceFill(['raw_for_guests' => true])->save();
        $post('0')->assertRedirect(route('app.albums.raw', $this->album));
        $this->assertFalse($this->album->refresh()->raw_for_guests);
    }

    public function test_a_guest_with_the_password_gets_verified_files_when_the_gallery_allows_it(): void
    {
        $raw = $this->raw('IMG_1.CR3');
        $unverified = $this->raw('IMG_2.CR3', verified: false);
        $this->offer();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);

        $this->getJson($this->filesUrl())->assertOk()
            ->assertExactJson(['files' => [['id' => $raw->id, 'name' => 'IMG_1.CR3', 'bytes' => 500, 'sha256' => str_repeat('a', 64)]], 'pending' => 1]);
        $this->getJson($this->fileUrl($raw))->assertOk()->assertJsonStructure(['url']);
        $this->getJson($this->fileUrl($unverified))->assertNotFound();
    }

    public function test_without_the_password_there_is_no_list_and_no_link(): void
    {
        $raw = $this->raw('IMG_1.CR3');
        $this->offer();

        $this->getJson($this->filesUrl())->assertForbidden();
        $this->getJson($this->fileUrl($raw))->assertForbidden();
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_an_open_gallery_a_switched_off_one_and_an_owner_without_plus_give_no_raw(): void
    {
        $raw = $this->raw('IMG_1.CR3');

        foreach ([true, false] as $switch) {
            $this->album->forceFill(['access_mode' => AccessMode::Open, 'raw_for_guests' => $switch])->save();
            $this->assertNothing($raw, 404);
        }

        $this->offer();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $this->album->forceFill(['raw_for_guests' => false])->save();
        $this->assertNothing($raw, 404);

        $this->album->forceFill(['raw_for_guests' => true])->save();
        $this->account->forceFill(['plan' => Plan::Free])->save();
        $this->assertNothing($raw, 404);
    }

    public function test_the_temporary_password_and_a_closed_or_blocked_gallery_give_no_raw(): void
    {
        $raw = $this->raw('IMG_1.CR3');
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary, 'raw_for_guests' => true,
            'temp_password_hash' => Hash::make('laikinas'), 'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);
        $this->assertNothing($raw, 403);

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->assertNothing($raw, 403);

        $this->offer();
        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->assertNothing($raw, 451);
    }

    public function test_a_guest_never_gets_a_deleted_file_or_one_of_another_gallery(): void
    {
        $deleted = $this->raw('IMG_1.CR3');
        $this->raws()->delete($this->album, [$deleted->id]);
        $this->offer();
        $other = $this->publishedAlbum('Kita');
        $foreign = $this->raws()->startUpload($other, 'IMG_9.CR3', 500, now()->addHour());
        $this->originals->put($foreign->original_key, 500);
        $this->raws()->markVerified($this->raws()->confirmUpload($foreign), str_repeat('b', 64));
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);

        $this->getJson($this->filesUrl())->assertOk()->assertExactJson(['files' => [], 'pending' => 0]);
        $this->getJson($this->fileUrl($deleted))->assertNotFound();
        $this->getJson($this->fileUrl($foreign))->assertNotFound();
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    /** Nei sąrašo, nei nuorodos. */
    private function assertNothing(RawFile $raw, int $status): void
    {
        $this->getJson($this->filesUrl())->assertStatus($status);
        $this->getJson($this->fileUrl($raw))->assertStatus($status);
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_the_guest_page_exists_only_where_raw_is_offered_and_returns_there_after_the_password(): void
    {
        $page = route('gallery.raw', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);
        $this->get($page)->assertNotFound();

        $this->offer();
        $this->get($page)->assertRedirect($this->urlOf($this->album));
        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect($page);
        $this->get($page)->assertOk()->assertSee('id="raw-download-config"', false)->assertSee('js/raw-download.js', false);
    }

    public function test_the_photographer_page_offers_the_download_the_switch_and_the_guest_link(): void
    {
        $page = route('app.albums.raw', $this->album);
        $this->asDevice($this->ownerDevice)->get($page)->assertDontSee('id="raw-download-config"', false)
            ->assertSee('name="raw_for_guests"', false);

        $this->raw('IMG_1.CR3');
        $this->offer();
        $html = (string) $this->asDevice($this->ownerDevice)->get($page)
            ->assertSee('id="raw-download-config"', false)
            ->assertSee(route('gallery.raw', ['photographer' => 'jonas', 'gallery' => $this->album->slug]))->getContent();
        $this->assertSame(1, substr_count($html, 'js/files.js'));
    }

    public function test_the_page_is_refused_like_the_files(): void
    {
        $url = route('gallery.raw', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary, 'raw_for_guests' => true,
            'temp_password_hash' => Hash::make('laikinas'), 'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);
        $this->get($url)->assertNotFound();

        $this->offer();
        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->get($url)->assertStatus(451);
    }

    private function offer(): void
    {
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas'), 'raw_for_guests' => true])->save();
    }

    private function filesUrl(): string
    {
        return route('gallery.raw.files', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);
    }

    private function fileUrl(RawFile $raw): string
    {
        return route('gallery.raw.download', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'raw' => $raw->id]);
    }

    private function raw(string $name, bool $verified = true): RawFile
    {
        $raw = $this->raws()->startUpload($this->album, $name, 500, now()->addHour());
        $this->originals->put($raw->original_key, 500);
        $raw = $this->raws()->confirmUpload($raw);

        if ($verified) {
            $this->raws()->markVerified($raw, str_repeat('a', 64));
        }

        return $raw->refresh();
    }

    private function raws(): RawTransitions
    {
        return $this->app->make(RawTransitions::class);
    }
}
