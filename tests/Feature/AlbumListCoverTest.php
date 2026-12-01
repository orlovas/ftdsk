<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Storage\PreviewStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 4 (4e-3b): maža viršelio miniatiūra albumų sąraše (D-123).
 */
class AlbumListCoverTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $first;

    private Photo $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->first = $this->ready('a.jpg');
        $this->second = $this->ready('b.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_without_a_choice_the_list_shows_the_first_visible_photo(): void
    {
        $this->assertCovers($this->listPage(), shown: [$this->first], hidden: [$this->second]);

        $this->first->previews()->where('variant', 'view')->delete();

        $this->assertCovers($this->listPage(), shown: [$this->second], hidden: [$this->first]);
    }

    public function test_the_list_shows_the_chosen_cover(): void
    {
        $this->album->forceFill(['cover_photo_id' => $this->second->id])->save();

        $this->assertCovers($this->listPage(), shown: [$this->second], hidden: [$this->first]);
    }

    public function test_a_chosen_photo_that_stops_being_visible_gives_way_to_the_first_one(): void
    {
        $this->album->forceFill(['cover_photo_id' => $this->second->id])->save();
        $this->second->previews()->where('variant', 'view')->delete();

        $this->assertCovers($this->listPage(), shown: [$this->first], hidden: [$this->second]);
    }

    public function test_every_album_gets_its_own_cover_and_one_without_photos_keeps_the_placeholder(): void
    {
        $firstAlbum = $this->album;
        $this->album = $this->publishedAlbum('Krikštynos');
        $other = $this->ready('c.jpg');
        $otherSecond = $this->ready('d.jpg');
        $this->publishedAlbum('Tuščias');
        $this->album = $firstAlbum;

        $response = $this->listPage();

        $this->assertCovers($response, shown: [$this->first, $other], hidden: [$this->second, $otherSecond]);
        $this->assertSame(2, substr_count($response->getContent(), 'class="cover-small"'));
        $this->assertSame(1, substr_count($response->getContent(), 'class="cover-placeholder"'));
    }

    public function test_another_photographer_does_not_get_these_previews(): void
    {
        $this->asDevice($this->signIn())->get(route('app.albums'))
            ->assertOk()
            ->assertDontSee($this->first->id)
            ->assertDontSee($this->second->id);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_albums(): void
    {
        $this->album->forceFill(['cover_photo_id' => $this->second->id])->save();
        $one = $this->queriesForList();

        foreach (['Krikštynos', 'Gimtadienis', 'Portretai'] as $title) {
            $this->album = $this->publishedAlbum($title);
            $this->album->forceFill(['cover_photo_id' => $this->ready($title.'.jpg')->id])->save();
        }

        $this->assertSame($one, $this->queriesForList());
    }

    private function listPage(): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertStatus(Response::HTTP_OK);
    }

    private function queriesForList(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->listPage();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /**
     * @param  list<Photo>  $shown
     * @param  list<Photo>  $hidden
     */
    private function assertCovers(TestResponse $response, array $shown, array $hidden): void
    {
        $previews = app(PreviewStore::class);

        foreach ($shown as $photo) {
            $response->assertSee('src="'.e($previews->url($this->keyOf($photo, 'thumb'))).'"', false);
        }

        foreach ($hidden as $photo) {
            $response->assertDontSee($photo->id);
        }
    }
}
