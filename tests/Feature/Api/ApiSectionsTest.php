<?php

namespace Tests\Feature\Api;

use App\Models\Album;
use App\Services\AlbumSections;
use App\Services\ApiTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * API įskiepiui: albumo skyriai (L3; docs/api.md).
 */
class ApiSectionsTest extends TestCase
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

    public function test_the_sections_of_another_accounts_album_do_not_exist(): void
    {
        $other = $this->accountOf($this->signIn());
        $foreign = Album::query()->create(['account_id' => $other->id, 'title' => 'Svetimas', 'slug' => 'svetimas-bcdfgh']);

        foreach ([['post', ''], ['patch', ''], ['put', '/order']] as [$method, $path]) {
            $this->api($method, '/albums/'.$foreign->id.'/sections'.$path, ['name' => 'x'])->assertNotFound()->assertJson(['error' => 'not_found']);
        }

        $this->assertNull($foreign->fresh()?->section_order);
    }

    public function test_without_a_token_an_album_that_exists_looks_like_one_that_does_not(): void
    {
        foreach ([$this->album->id, str_repeat('0', 26)] as $id) {
            $this->asNewBrowser();
            $this->postJson('/api/v1/albums/'.$id.'/sections', ['name' => 'x'])->assertUnauthorized()->assertJson(['error' => 'unauthorized']);
        }
    }

    public function test_a_request_holding_an_older_album_does_not_drop_a_section_added_meanwhile(): void
    {
        $sections = app(AlbumSections::class);
        $older = Album::query()->findOrFail($this->album->id);

        $sections->add($this->album, 'Rytas');
        $sections->add($older, 'Vakaras');

        $this->assertSame(['Rytas', 'Vakaras'], $this->album->fresh()?->section_order);
    }

    public function test_renaming_takes_the_trashed_photos_along_and_refuses_names_that_grow_too_long(): void
    {
        $trashed = $this->ready('Vakaras/a.jpg');
        $trashed->forceFill(['deleted_at' => now()])->save();
        $this->ready('Vakaras/'.str_repeat('b', 490).'.jpg');
        $path = '/albums/'.$this->album->id.'/sections';

        $this->api('patch', $path, ['from' => 'Vakaras', 'to' => str_repeat('c', 100)])->assertStatus(422)->assertJson(['error' => 'invalid_request']);
        $this->api('patch', $path, ['from' => 'Vakaras', 'to' => 'Naktis'])->assertOk();

        $this->assertSame('Naktis/a.jpg', $trashed->fresh()?->original_name);
    }

    private function sections(): string
    {
        return '/albums/'.$this->album->id.'/sections';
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
