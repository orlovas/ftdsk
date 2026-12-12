<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumTrash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * F3: šiukšlinės ekranai fotografo kabinete.
 */
class TrashScreensTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_a_deleted_photo_can_be_restored_and_counts_again(): void
    {
        [$first, $second] = [$this->uploaded('a.jpg', 1000), $this->uploaded('b.jpg', 2000)];
        $this->deletePhotos($first);
        $this->assertSame(2000, $this->account->refresh()->bytes_originals);

        $this->get($this->photoTrash())->assertOk()->assertSee('value="'.$first->id.'"', false)->assertDontSee($second->id);
        $this->post($this->photoTrash(), ['photos' => [$first->id]])
            ->assertRedirect($this->photoTrash())
            ->assertSessionHas('photos_restored', 1);

        $this->assertNull($first->refresh()->deleted_at);
        $this->assertSame(3000, $this->account->refresh()->bytes_originals);
        $this->asNewBrowser()->get($this->urlOf($this->album))->assertOk()->assertSee($first->id);
    }

    public function test_nothing_is_restored_when_it_does_not_fit_the_quota(): void
    {
        $photo = $this->uploaded('a.jpg', 1000);
        $this->deletePhotos($photo);
        // Kol nuotrauka šiukšlinėje, vietą užėmė kiti failai.
        $this->account->forceFill(['bytes_originals' => 1_000_000_000_000])->save();

        $this->post($this->photoTrash(), ['photos' => [$photo->id]])->assertSessionHasErrors('trash');
        $this->assertNotNull($photo->refresh()->deleted_at);
        $this->assertSame(1_000_000_000_000, $this->account->refresh()->bytes_originals);
    }

    public function test_a_trashed_gallery_disappears_and_returns_with_the_photos_deleted_with_it(): void
    {
        [$kept, $removed] = [$this->uploaded('a.jpg', 1000), $this->uploaded('b.jpg', 2000)];
        $this->deletePhotos($removed);
        $url = $this->urlOf($this->album);
        $this->travel(1)->minutes();

        $this->asDevice($this->ownerDevice)->post($this->deleteUrl(), ['confirm' => '1'])->assertRedirect(route('app.trash'));

        $this->assertSame(0, $this->account->refresh()->bytes_originals);
        $this->get(route('app.albums.show', ['album' => $this->album->id]))->assertNotFound();
        $this->get(route('app.trash'))->assertOk()->assertSee($this->album->title);
        $this->asNewBrowser()->get($url)->assertNotFound();

        $this->asDevice($this->ownerDevice)->post(route('app.trash.albums.restore', ['album' => $this->album->id]))
            ->assertSessionHas('trash_restored');

        $this->assertNull(Album::query()->findOrFail($this->album->id)->trashed_at);
        $this->assertNull($kept->refresh()->deleted_at);
        $this->assertNotNull($removed->refresh()->deleted_at);
        $this->assertSame(1000, $this->account->refresh()->bytes_originals);
        $this->asNewBrowser()->get($url)->assertOk()->assertSee($kept->id)->assertDontSee($removed->id);
    }

    public function test_another_account_cannot_see_or_restore_the_trash(): void
    {
        $this->uploaded('a.jpg');
        app(AlbumTrash::class)->trash($this->album);
        $stranger = $this->signIn();

        $this->asDevice($stranger)->get(route('app.trash'))->assertOk()->assertDontSee($this->album->title);
        $this->post(route('app.trash.albums.restore', ['album' => $this->album->id]))->assertNotFound();
        $this->assertNotNull($this->album->refresh()->trashed_at);
    }

    private function deletePhotos(Photo ...$photos): void
    {
        $this->asDevice($this->ownerDevice)->post(
            route('app.albums.photos.delete', ['album' => $this->album->id]),
            ['photos' => array_map(fn (Photo $photo) => $photo->id, $photos), 'confirm' => '1'],
        )->assertSessionHasNoErrors();
    }

    private function photoTrash(): string
    {
        return route('app.albums.trash', ['album' => $this->album->id]);
    }

    private function deleteUrl(): string
    {
        return route('app.albums.delete', ['album' => $this->album->id]);
    }
}
