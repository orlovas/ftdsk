<?php

namespace Tests\Feature\Api;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Jobs\ProcessPhoto;
use App\Models\Album;
use App\Models\Photo;
use App\Services\ApiTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Įkėlimas per API: tas pats kelias kaip naršyklėje (UploadIntake → pasirašyta nuoroda → patikra), tik su ftdsk+ (L8),
 * ir pakeitimas pagal id be dublio (L2; docs/api.md).
 */
class ApiUploadTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->account->forceFill(['plan' => Plan::Plus, 'plan_until' => now()->addYear()])->save();
        $this->secret = app(ApiTokens::class)->issue($this->account, 'Lightroom')['secret'];
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_without_ftdsk_plus_uploading_is_refused_and_the_token_stays(): void
    {
        $this->account->forceFill(['plan_until' => now()->subDay()])->save();

        $this->open('a.jpg', 1000)->assertForbidden()->assertJson(['error' => 'plan_required']);

        $this->assertSame(0, Photo::query()->count());
        $this->api('get', '/me')->assertOk();
    }

    public function test_a_photo_is_opened_put_and_completed(): void
    {
        $response = $this->open('Ceremonija/a.jpg', 1000)->assertCreated()
            ->assertJsonPath('state', PhotoStatus::Uploading->value)
            ->assertJsonStructure(['photo_id', 'name', 'state', 'upload' => ['url', 'headers', 'expires_at']]);
        $photo = Photo::query()->findOrFail($response->json('photo_id'));
        $this->originals->put($photo->original_key, 1000);

        $this->complete($photo->id)->assertOk()->assertJsonPath('state', PhotoStatus::Processing->value);

        Queue::assertPushed(ProcessPhoto::class);
        // Pakartota užklausa nieko nebekeičia.
        $this->open('Ceremonija/a.jpg', 1000)->assertOk()->assertJson(['photo_id' => $photo->id, 'upload' => null]);
    }

    public function test_a_blocked_album_refuses_opening_replacing_and_completing_uploads(): void
    {
        $old = $this->ready('Vakaras/a.jpg');
        $response = $this->open('b.jpg', 1000)->assertCreated();
        $pending = Photo::query()->findOrFail($response->json('photo_id'));
        $this->originals->put($pending->original_key, 1000);
        $before = Photo::query()->count();

        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Priežastis.'])->save();

        $this->open('new.jpg', 1000)->assertForbidden()->assertJson(['error' => 'album_blocked']);
        $this->open('renamed.jpg', 1000, ['replace_photo_id' => $old->id])->assertForbidden()->assertJson(['error' => 'album_blocked']);
        $this->complete($pending->id)->assertForbidden()->assertJson(['error' => 'album_blocked']);

        $this->assertSame($before, Photo::query()->count());
        $this->assertSame(PhotoStatus::Uploading, $pending->fresh()?->status);
        $this->assertNull($old->fresh()?->deleted_at);
    }

    public function test_another_file_with_a_taken_name_is_kept_beside_it(): void
    {
        $first = $this->accepted('a.jpg');

        $response = $this->open('a.jpg', 2000)->assertCreated()->assertJsonPath('name', 'a (2).jpg');
        $photo = Photo::query()->findOrFail($response->json('photo_id'));
        $this->originals->put($photo->original_key, 2000);
        $this->complete($photo->id)->assertOk();

        $this->assertNull($first->fresh()?->deleted_at);
        $this->open('a.jpg', 2000)->assertOk()->assertJson(['photo_id' => $photo->id, 'upload' => null]);
    }

    public function test_replacing_by_id_takes_the_old_name_place_and_cover(): void
    {
        $old = $this->ready('Vakaras/a.jpg');
        $old->forceFill(['position' => 7])->save();
        $this->album->forceFill(['cover_photo_id' => $old->id])->save();

        // Tas pats dydis, kitas turinys: be id tai būtų „jau įkelta“.
        $response = $this->open('renamed.jpeg', 1000, ['replace_photo_id' => $old->id])->assertCreated()
            ->assertJsonPath('name', 'Vakaras/a.jpg');
        $new = Photo::query()->findOrFail($response->json('photo_id'));
        $this->assertNotSame($old->id, $new->id);
        $this->originals->put($new->original_key, 1000);
        $this->complete($new->id)->assertOk();

        $this->assertNotNull($old->fresh()?->deleted_at);
        $this->assertSame(7, $new->fresh()?->position);
        $this->assertSame($new->id, $this->album->fresh()?->cover_photo_id);
    }

    public function test_replacing_with_the_same_content_uploads_nothing(): void
    {
        $old = $this->ready('a.jpg');

        $this->open('a.jpg', 1000, ['replace_photo_id' => $old->id, 'sha256' => (string) $old->sha256])
            ->assertOk()->assertJson(['photo_id' => $old->id, 'upload' => null]);

        $this->assertSame(1, Photo::query()->count());
    }

    public function test_a_replacement_must_be_the_same_format_and_an_existing_photo(): void
    {
        $old = $this->ready('a.jpg');

        $this->open('a.png', 900, ['replace_photo_id' => $old->id])->assertStatus(422)->assertJson(['error' => 'extension_mismatch']);
        $this->open('a.jpg', 900, ['replace_photo_id' => str_repeat('0', 26)])->assertNotFound();
    }

    public function test_files_that_do_not_fit_are_refused_with_their_own_code(): void
    {
        $this->open('a.exe', 1000)->assertStatus(422)->assertJson(['error' => 'unsupported_format']);
        $this->open('a.jpg', 0)->assertStatus(422)->assertJson(['error' => 'empty_file']);
        $this->open('a.jpg', (int) config('ftdsk.upload.max_file_bytes') + 1)->assertStatus(422)->assertJson(['error' => 'file_too_large']);

        $this->account->forceFill(['quota_bytes' => 500])->save();
        $this->open('a.jpg', 1000)->assertStatus(422)->assertJson(['error' => 'quota_exceeded']);

        $this->assertSame(0, Photo::query()->count());
    }

    public function test_completing_reports_what_went_wrong(): void
    {
        $missing = (string) $this->open('a.jpg', 1000)->json('photo_id');
        $this->complete($missing)->assertStatus(422)->assertJson(['error' => 'upload_failed']);

        $foreign = Photo::query()->findOrFail($this->open('b.jpg', 4)->json('photo_id'));
        $this->originals->putContents($foreign->original_key, 'abcd');
        $this->complete($foreign->id, ['sha256' => hash('sha256', 'wxyz')])->assertStatus(409)->assertJson(['error' => 'checksum_mismatch']);

        $down = Photo::query()->findOrFail($this->open('c.jpg', 1000)->json('photo_id'));
        $this->originals->down = true;
        $this->complete($down->id)->assertStatus(503)->assertJson(['error' => 'storage_unavailable']);

        $this->complete(str_repeat('0', 26))->assertNotFound();
    }

    public function test_repeating_a_replacement_that_was_already_accepted_uploads_nothing(): void
    {
        $old = $this->ready('a.jpg');
        $sha256 = hash('sha256', 'abcd');
        $replace = ['replace_photo_id' => $old->id, 'sha256' => $sha256];
        $new = Photo::query()->findOrFail($this->open('a.jpg', 4, $replace)->assertCreated()->json('photo_id'));
        // Ryšys nutrūko prieš „complete“: failą priėmė šlavėjas ir senąją perkėlė į šiukšlinę.
        $this->originals->putContents($new->original_key, 'abcd');
        $this->travel((int) config('ftdsk.upload.url_ttl_minutes') + 1)->minutes();
        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();
        $this->processed($new->refresh());
        $this->assertNotNull($old->fresh()?->deleted_at);

        $this->open('a.jpg', 4, $replace)->assertOk()->assertJson(['photo_id' => $new->id, 'upload' => null]);
    }

    public function test_an_unfinished_replacement_continues_with_the_same_photo(): void
    {
        $old = $this->ready('a.jpg');
        $first = $this->open('a.jpg', 1000, ['replace_photo_id' => $old->id])->assertCreated()->json('photo_id');

        $this->open('a.jpg', 1000, ['replace_photo_id' => $old->id])->assertCreated()->assertJsonPath('photo_id', $first);
    }

    public function test_another_account_cannot_be_reached_by_album_or_photo_id(): void
    {
        $other = $this->accountOf($this->signIn());
        $own = $this->album;
        $foreignAlbum = Album::query()->create(['account_id' => $other->id, 'title' => 'Svetimas', 'slug' => 'svetimas-bcdfgh']);
        $this->album = $foreignAlbum;
        $foreign = $this->accepted('a.jpg');

        $this->open('b.jpg', 1000)->assertNotFound();
        $this->complete($foreign->id)->assertNotFound();

        $this->album = $own;
        $this->open('a.jpg', 900, ['replace_photo_id' => $foreign->id])->assertNotFound();
        $this->complete($foreign->id)->assertNotFound();

        $this->assertSame(1, Photo::query()->count());
    }

    public function test_a_name_that_cannot_be_stored_is_refused(): void
    {
        $this->open("a\x01.jpg", 1000)->assertStatus(422)->assertJson(['fields' => ['name']]);

        $long = str_repeat('a', 508).'.jpg';
        $this->accepted($long);
        $this->open($long, 2000)->assertStatus(422)->assertJson(['fields' => ['name']]);

        $this->assertSame(1, Photo::query()->count());
    }

    /**
     * @param  array<string, string>  $extra
     * @return TestResponse<Response>
     */
    private function open(string $name, int $size, array $extra = []): TestResponse
    {
        return $this->api('post', '/albums/'.$this->album->id.'/uploads', ['name' => $name, 'size' => $size] + $extra);
    }

    /**
     * @param  array<string, string>  $data
     * @return TestResponse<Response>
     */
    private function complete(string $photoId, array $data = []): TestResponse
    {
        return $this->api('post', '/albums/'.$this->album->id.'/uploads/'.$photoId.'/complete', $data);
    }

    /**
     * @param  'get'|'post'  $method
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function api(string $method, string $path, array $data = []): TestResponse
    {
        $this->asNewBrowser();

        return $this->withToken($this->secret)->json(strtoupper($method), '/api/v1'.$path, $data);
    }
}
