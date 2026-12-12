<?php

namespace Tests\Feature;

use App\Zip\ZipPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * F2: fotografas ištrina nuotraukas. Jos dingsta iš galerijos, ZIP ir skaičiaus, vieta atsilaisvina, objektai lieka.
 */
class PhotoDeleteTest extends TestCase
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

    public function test_deleted_photos_leave_the_gallery_the_zip_and_the_quota_but_stay_in_storage(): void
    {
        [$first, $second, $third] = [$this->uploaded('a.jpg', 1000), $this->uploaded('b.jpg', 2000), $this->uploaded('c.jpg', 3000)];

        $this->asDevice($this->ownerDevice)->get($this->screen())->assertOk()->assertSee('value="'.$second->id.'"', false);
        $this->post($this->action(), ['photos' => [$first->id, $second->id], 'confirm' => '1'])
            ->assertRedirect($this->screen())
            ->assertSessionHas('photos_deleted', 2);

        $this->assertNotNull($first->refresh()->deleted_at);
        $this->assertNull($third->refresh()->deleted_at);
        $this->assertSame(3000, $this->account->refresh()->bytes_originals);
        $this->assertArrayHasKey($first->original_key, $this->originals->contents);

        $planned = app(ZipPlanner::class)->plan($this->album->refresh());
        $this->assertSame(['c.jpg'], array_column($planned[0]->files, 'name'));
        $this->asNewBrowser()->get($this->urlOf($this->album))->assertOk()
            ->assertDontSee($first->id)->assertDontSee($second->id)->assertSee($third->id);
        $this->get($this->photoUrlOf($first))->assertNotFound();
        $this->get($this->downloadUrlOf($first))->assertNotFound();

        // Pakartotas siuntimas vietos antrą kartą neatlaisvina.
        $this->asDevice($this->ownerDevice)->post($this->action(), ['photos' => [$first->id], 'confirm' => '1'])
            ->assertSessionHas('photos_deleted', 0);
        $this->assertSame(3000, $this->account->refresh()->bytes_originals);
    }

    public function test_nothing_is_deleted_without_the_confirmation_or_a_selection(): void
    {
        $photo = $this->uploaded('a.jpg');

        $this->asDevice($this->ownerDevice)->post($this->action(), ['photos' => [$photo->id]])->assertSessionHasErrors('confirm');
        $this->post($this->action(), ['confirm' => '1'])->assertSessionHasErrors('photos');

        $this->assertNull($photo->refresh()->deleted_at);
    }

    public function test_only_the_owner_deletes_and_only_inside_the_album(): void
    {
        $photo = $this->uploaded('a.jpg');
        $other = $this->publishedAlbum('Krikštynos');
        $stranger = $this->signIn();

        $this->asDevice($stranger)->post($this->action(), ['photos' => [$photo->id], 'confirm' => '1'])->assertNotFound();
        $this->asNewBrowser()->post($this->action(), ['photos' => [$photo->id], 'confirm' => '1'])->assertUnauthorized();
        $this->asDevice($this->ownerDevice)
            ->post(route('app.albums.photos.delete', ['album' => $other->id]), ['photos' => [$photo->id], 'confirm' => '1'])
            ->assertSessionHas('photos_deleted', 0);

        $this->assertNull($photo->refresh()->deleted_at);
    }

    private function screen(): string
    {
        return route('app.albums.photos', ['album' => $this->album->id]);
    }

    private function action(): string
    {
        return route('app.albums.photos.delete', ['album' => $this->album->id]);
    }
}
