<?php

namespace Tests\Feature;

use App\Models\Album;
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
        $second = $this->publishedAlbum('Krikštynos');
        $this->album = $second;
        $other = $this->ready('c.jpg');
        $otherChosen = $this->ready('d.jpg');
        $second->forceFill(['cover_photo_id' => $otherChosen->id])->save();
        $empty = $this->publishedAlbum('Tuščias');
        $this->album = $firstAlbum;

        $response = $this->listPage();

        // Kiekviena miniatiūra – savo albumo eilutėje: pirmame pirmoji, antrame pasirinktoji (ne pirmoji).
        $this->assertStringContainsString($this->thumbOf($this->first), $this->rowOf($response, $firstAlbum));
        $this->assertStringContainsString($this->thumbOf($otherChosen), $this->rowOf($response, $second));
        $this->assertStringContainsString('class="cover-placeholder"', $this->rowOf($response, $empty));
        $this->assertCovers($response, shown: [$this->first, $otherChosen], hidden: [$this->second, $other]);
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

    private function thumbOf(Photo $photo): string
    {
        return 'src="'.e(app(PreviewStore::class)->url($this->keyOf($photo, 'thumb'))).'"';
    }

    private function rowOf(TestResponse $response, Album $album): string
    {
        $url = 'href="'.route('app.albums.show', ['album' => $album->id]).'"';
        $rows = array_filter(explode('<tr>', $response->getContent()), fn (string $row) => str_contains($row, $url));

        $this->assertCount(1, $rows);

        return reset($rows);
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
        foreach ($shown as $photo) {
            $response->assertSee($this->thumbOf($photo), false);
        }

        foreach ($hidden as $photo) {
            $response->assertDontSee($photo->id);
        }
    }
}
