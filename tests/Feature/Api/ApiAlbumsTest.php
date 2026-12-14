<?php

namespace Tests\Feature\Api;

use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Models\Photo;
use App\Services\ApiTokens;
use App\Support\PhotoOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * API įskiepiui: albumai, skyriai, tvarka, trynimas į šiukšlinę (L2–L4; docs/api.md).
 */
class ApiAlbumsTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->secret = app(ApiTokens::class)->issue($this->account, 'Lightroom')['secret'];
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_only_own_albums_outside_the_trash_are_listed(): void
    {
        $trashed = $this->publishedAlbum('Old');
        $trashed->forceFill(['trashed_at' => now()])->save();
        $this->foreignAlbum();

        $response = $this->api('get', '/albums')->assertOk();

        $this->assertSame([$this->album->id], array_column((array) $response->json('albums'), 'id'));
        $response->assertJsonPath('albums.0.title', 'Vestuvės')->assertJsonPath('albums.0.url', $this->urlOf($this->album));
    }

    public function test_an_album_is_created_and_renamed_without_changing_its_address(): void
    {
        $id = $this->api('post', '/albums', ['title' => 'Ieva ir Tomas'])->assertCreated()->json('id');
        $album = Album::query()->findOrFail($id);
        $this->assertSame($this->account->id, $album->account_id);

        $this->api('patch', '/albums/'.$id, ['title' => 'Ieva ir Tomas 2026'])->assertOk()->assertJsonPath('title', 'Ieva ir Tomas 2026');

        $this->assertSame($album->slug, $album->fresh()?->slug);
        $this->api('post', '/albums', [])->assertStatus(422)->assertJson(['error' => 'invalid_request', 'fields' => ['title']]);
    }

    public function test_another_accounts_album_and_a_trashed_one_do_not_exist(): void
    {
        $foreign = $this->foreignAlbum();
        $trashed = $this->publishedAlbum('Old');
        $trashed->forceFill(['trashed_at' => now()])->save();

        foreach ([$foreign, $trashed] as $album) {
            $base = '/albums/'.$album->id;

            foreach ([['get', ''], ['patch', ''], ['post', '/sections'], ['patch', '/sections'], ['put', '/sections/order'],
                ['put', '/order'], ['delete', '/photos/'.str_repeat('0', 26)]] as [$method, $path]) {
                $this->api($method, $base.$path, ['title' => 'x', 'name' => 'x'])->assertNotFound()->assertJson(['error' => 'not_found']);
            }
        }

        $this->assertSame('Svetimas', $foreign->fresh()?->title);
    }

    public function test_an_album_shows_its_sections_and_photos_in_gallery_order(): void
    {
        $second = $this->ready('Vakaras/IMG_2.jpg');
        $first = $this->ready('IMG_1.jpg');

        $this->api('get', '/albums/'.$this->album->id)->assertOk()
            ->assertJsonPath('sections', ['Vakaras'])
            ->assertJsonPath('photos.0.id', $first->id)
            ->assertJsonPath('photos.0.section', '')
            ->assertJsonPath('photos.1.id', $second->id)
            ->assertJsonPath('photos.1.name', 'Vakaras/IMG_2.jpg')
            ->assertJsonPath('photos.1.state', PhotoStatus::Ready->value);
    }

    public function test_a_section_can_be_added_before_it_has_photos(): void
    {
        $this->ready('Ceremonija/IMG_1.jpg');

        $this->api('post', $this->sections(), ['name' => 'Vakaras'])->assertCreated()->assertJsonPath('sections', ['Ceremonija', 'Vakaras']);
        $this->api('post', $this->sections(), ['name' => 'vakaras'])->assertOk()->assertJsonPath('sections', ['Ceremonija', 'Vakaras']);

        foreach (['', 'a/b', 'a\\b', '..'] as $bad) {
            $this->api('post', $this->sections(), ['name' => $bad])->assertStatus(422);
        }
    }

    public function test_renaming_a_section_renames_its_photos_and_keeps_its_place(): void
    {
        $photo = $this->ready('Ceremonija/sub/IMG_1.jpg');
        $other = $this->ready('Vakaras/IMG_2.jpg');
        $this->api('put', $this->sections().'/order', ['names' => ['Vakaras', 'Ceremonija']])->assertOk();

        $this->api('patch', $this->sections(), ['from' => 'Ceremonija', 'to' => 'Bažnyčia'])->assertOk()
            ->assertJsonPath('sections', ['Vakaras', 'Bažnyčia']);

        $this->assertSame('Bažnyčia/sub/IMG_1.jpg', $photo->fresh()?->original_name);
        $this->assertSame('Vakaras/IMG_2.jpg', $other->fresh()?->original_name);

        $this->api('patch', $this->sections(), ['from' => 'Bažnyčia', 'to' => 'vakaras'])
            ->assertStatus(409)->assertJson(['error' => 'section_exists']);
        $this->api('patch', $this->sections(), ['from' => 'Nėra', 'to' => 'x'])->assertNotFound();
        $this->api('patch', $this->sections(), ['from' => 'Vakaras', 'to' => 'VAKARAS'])->assertOk();
        $this->assertSame('VAKARAS/IMG_2.jpg', $other->fresh()?->original_name);
    }

    public function test_listed_photos_go_first_and_the_order_becomes_manual(): void
    {
        $a = $this->ready('a.jpg');
        $b = $this->ready('b.jpg');
        $c = $this->ready('c.jpg');

        $this->api('put', $this->order(), ['photo_ids' => [$c->id, $a->id]])->assertOk()
            ->assertJsonPath('photo_ids', [$c->id, $a->id, $b->id]);

        $this->assertSame(PhotoOrder::MANUAL, $this->album->fresh()?->sort_mode);
        $this->assertSame([1, 2, 3], [$c->fresh()?->position, $a->fresh()?->position, $b->fresh()?->position]);

        $this->api('put', $this->order(), ['photo_ids' => [str_repeat('0', 26)]])->assertStatus(422);
        $this->api('put', $this->order(), ['photo_ids' => []])->assertStatus(422);
    }

    public function test_deleting_moves_the_photo_to_the_trash_and_keeps_the_original(): void
    {
        $photo = $this->ready('a.jpg');
        $url = '/albums/'.$this->album->id.'/photos/'.$photo->id;

        $this->api('delete', $url)->assertOk()->assertJson(['deleted' => true]);
        $this->api('delete', $url)->assertOk()->assertJson(['deleted' => false]);

        $this->assertNotNull(Photo::query()->inTrash()->find($photo->id));
        $this->assertArrayHasKey($photo->original_key, $this->originals->objects);
        $this->api('delete', '/albums/'.$this->album->id.'/photos/'.str_repeat('0', 26))->assertNotFound();
    }

    private function foreignAlbum(): Album
    {
        $other = $this->accountOf($this->signIn());

        return Album::query()->create(['account_id' => $other->id, 'title' => 'Svetimas', 'slug' => 'svetimas-bcdfgh']);
    }

    private function sections(): string
    {
        return '/albums/'.$this->album->id.'/sections';
    }

    private function order(): string
    {
        return '/albums/'.$this->album->id.'/order';
    }

    /**
     * @param  'get'|'post'|'patch'|'put'|'delete'  $method
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function api(string $method, string $path, array $data = []): TestResponse
    {
        $this->asNewBrowser();

        return $this->withToken($this->secret)->json(strtoupper($method), '/api/v1'.$path, $data);
    }
}
