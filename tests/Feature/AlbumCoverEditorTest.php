<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Photo;
use App\Storage\PreviewStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Viršelio kadro redaktorius kabinete (etapas 6.3): ką jis gauna iš serverio ir ką siunčia atgal.
 */
class AlbumCoverEditorTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $wide;

    private Photo $tall;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->wide = $this->ready('a.jpg', 6000, 4000);
        $this->tall = $this->ready('b.jpg', 4000, 6000);
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    /** @param array<string, mixed> $columns */
    private function screen(array $columns = []): TestResponse
    {
        Album::query()->findOrFail($this->album->id)->forceFill($columns)->save();

        return $this->asDevice($this->ownerDevice)->get(route('app.albums.cover', ['album' => $this->album->id]))->assertOk();
    }

    /** @return array<string, mixed> */
    private function state(TestResponse $response): array
    {
        $this->assertSame(1, preg_match('#data-cover-editor="([^"]*)"#', (string) $response->getContent(), $found));

        return json_decode(html_entity_decode($found[1]), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_without_a_choice_the_editor_shows_the_first_photo_and_no_frames(): void
    {
        $response = $this->screen();
        $state = $this->state($response);

        $this->assertSame($this->wide->id, $state['photo']);
        $this->assertNull($state['phonePhoto']);
        $this->assertNull($state['desktopFrame']);
        $this->assertNull($state['phoneFrame']);
        $this->assertSame(app(PreviewStore::class)->url($this->tall->variantKey('view')), $state['photos'][$this->tall->id]['view']);
        $this->assertSame([4000, 6000], [$state['photos'][$this->tall->id]['width'], $state['photos'][$this->tall->id]['height']]);
        $response->assertSee(__('ftdsk.cover.editor.phone'))->assertSee(__('ftdsk.cover.editor.desktop'))->assertSee('max="2"', false);
    }

    public function test_the_editor_starts_from_what_the_guest_sees(): void
    {
        $columns = ['cover_photo_id' => $this->wide->id, 'cover_phone_photo_id' => $this->tall->id,
            'cover_phone_frame' => ['mode' => 'fill', 'x' => 0.2, 'y' => 0.25, 'zoom' => 1.5],
            'cover_desktop_frame' => ['x' => 0.1, 'y' => 0.9, 'zoom' => 2]];
        $state = $this->state($this->screen($columns));

        $this->assertSame($this->tall->id, $state['phonePhoto']);
        $this->assertEquals($columns['cover_phone_frame'], $state['phoneFrame']);
        $this->assertEquals($columns['cover_desktop_frame'], $state['desktopFrame']);

        // Pasirinkta nuotrauka dingo – svečias mato pirmąją be kadro, redaktorius tą patį.
        $this->transitions->delete($this->album, [$this->wide->id]);
        $state = $this->state($this->screen());

        $this->assertSame($this->tall->id, $state['photo']);
        $this->assertNull($state['desktopFrame']);
    }

    public function test_what_the_editor_posts_is_saved(): void
    {
        $post = fn (array $fields) => $this->asDevice($this->ownerDevice)
            ->post(route('app.albums.cover.update', ['album' => $this->album->id]), $fields)
            ->assertSessionHasNoErrors();

        $post(['photo' => $this->wide->id, 'phone_photo' => $this->tall->id, 'desktop_frame' => ['x' => '0.1', 'y' => '0.9', 'zoom' => '2'],
            'phone_frame' => ['mode' => 'whole']]);
        $album = Album::query()->findOrFail($this->album->id);
        $this->assertSame($this->wide->id, $album->cover_photo_id);
        $this->assertSame($this->tall->id, $album->cover_phone_photo_id);
        $this->assertSame(['mode' => 'whole'], $album->cover_phone_frame);

        // „Atstatyti“ ir „Išsaugoti“: tušti laukai išvalo tris stulpelius, viršelis lieka.
        $post(['photo' => $this->wide->id, 'phone_photo' => '', 'desktop_frame' => '', 'phone_frame' => '']);
        $album->refresh();
        $this->assertSame($this->wide->id, $album->cover_photo_id);
        $this->assertNull($album->cover_phone_photo_id);
        $this->assertNull($album->cover_phone_frame);
        $this->assertNull($album->cover_desktop_frame);
    }

    public function test_a_choice_hidden_in_the_trash_survives_a_save_that_does_not_touch_it(): void
    {
        $frame = ['mode' => 'fill', 'x' => 0.2, 'y' => 0.25, 'zoom' => 1.5];
        $this->screen(['cover_photo_id' => $this->wide->id, 'cover_phone_photo_id' => $this->tall->id, 'cover_phone_frame' => $frame]);
        $this->transitions->delete($this->album, [$this->tall->id]);

        // Redaktorius siunčia tik tai, kas jame keista: čia – kompiuterio kadrą.
        $this->asDevice($this->ownerDevice)
            ->post(route('app.albums.cover.update', ['album' => $this->album->id]), ['photo' => $this->wide->id, 'desktop_frame' => ['x' => 0.1, 'y' => 0.9, 'zoom' => 2]])
            ->assertSessionHasNoErrors();

        $album = Album::query()->findOrFail($this->album->id);
        $this->assertSame($this->tall->id, $album->cover_phone_photo_id);
        $this->assertEquals($frame, $album->cover_phone_frame);
    }

    public function test_a_rejected_frame_is_explained_on_the_screen(): void
    {
        $this->asDevice($this->ownerDevice)->from(route('app.albums.cover', ['album' => $this->album->id]))
            ->followingRedirects()
            ->post(route('app.albums.cover.update', ['album' => $this->album->id]), ['photo' => $this->wide->id, 'desktop_frame' => ['x' => 5, 'y' => 0, 'zoom' => 1]])
            ->assertSee(__('ftdsk.cover.invalid'));
    }

    public function test_an_album_without_photos_has_no_editor(): void
    {
        $empty = $this->publishedAlbum('Krikštynos');

        $this->asDevice($this->ownerDevice)->get(route('app.albums.cover', ['album' => $empty->id]))
            ->assertOk()
            ->assertDontSee('data-cover-editor', false);
    }
}
