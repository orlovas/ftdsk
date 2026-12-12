<?php

namespace Tests\Feature;

use App\Enums\PhotoStatus;
use App\Exceptions\QuotaExceeded;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumTrash;
use App\Zip\ZipPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * F3 (D-358): ištrintas nuotraukas ir galerijas 14 dienų galima atkurti; vieta kvotoje atsilaisvina ir grįžta.
 */
class TrashTest extends TestCase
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
        $this->transitions->delete($this->album, [$first->id]);
        $this->assertSame(2000, $this->account->refresh()->bytes_originals);

        $this->assertSame(1, $this->transitions->restore($this->album, [$first->id, $second->id]));

        $this->assertNull($first->refresh()->deleted_at);
        $this->assertSame(3000, $this->account->refresh()->bytes_originals);
        $this->asNewBrowser()->get($this->urlOf($this->album))->assertOk()->assertSee($first->id);
    }

    public function test_after_the_term_a_photo_cannot_be_restored(): void
    {
        $photo = $this->uploaded('a.jpg', 1000);
        $this->transitions->delete($this->album, [$photo->id]);
        $this->travel((int) config('ftdsk.trash.days'))->days();

        $this->assertSame(0, $this->transitions->restore($this->album, [$photo->id]));
        $this->assertNotNull($photo->refresh()->deleted_at);
        $this->assertSame(0, Photo::query()->inTrash()->count());
    }

    public function test_nothing_is_restored_when_it_does_not_fit_the_quota(): void
    {
        $photo = $this->uploaded('a.jpg', 1000);
        $this->transitions->delete($this->album, [$photo->id]);
        // Kol nuotrauka šiukšlinėje, vietą užėmė kiti failai.
        $this->account->forceFill(['bytes_originals' => 1_000_000_000_000])->save();

        try {
            $this->transitions->restore($this->album, [$photo->id]);
            $this->fail('A photo that does not fit was restored.');
        } catch (QuotaExceeded) {
            $this->assertNotNull($photo->refresh()->deleted_at);
            $this->assertSame(1_000_000_000_000, $this->account->refresh()->bytes_originals);
        }
    }

    public function test_a_trashed_gallery_disappears_and_returns_with_the_photos_deleted_with_it(): void
    {
        [$kept, $removed] = [$this->uploaded('a.jpg', 1000), $this->uploaded('b.jpg', 2000)];
        $this->transitions->delete($this->album, [$removed->id]);
        $url = $this->urlOf($this->album);
        $this->travel(1)->minutes();

        app(AlbumTrash::class)->trash($this->album);

        $this->assertSame(0, $this->account->refresh()->bytes_originals);
        $this->asNewBrowser()->get($url)->assertNotFound();
        $this->asDevice($this->ownerDevice)->get(route('app.albums.show', ['album' => $this->album->id]))->assertNotFound();

        $this->assertTrue(app(AlbumTrash::class)->restore($this->album));

        $this->assertNull(Album::query()->findOrFail($this->album->id)->trashed_at);
        $this->assertNull($kept->refresh()->deleted_at);
        $this->assertNotNull($removed->refresh()->deleted_at);
        $this->assertSame(1000, $this->account->refresh()->bytes_originals);
        $this->asNewBrowser()->get($url)->assertOk()->assertSee($kept->id)->assertDontSee($removed->id);
    }

    public function test_a_gallery_cannot_be_restored_after_the_term(): void
    {
        $this->uploaded('a.jpg', 1000);
        app(AlbumTrash::class)->trash($this->album);
        $this->travel((int) config('ftdsk.trash.days'))->days();

        $this->assertFalse(app(AlbumTrash::class)->restore($this->album));
        $this->assertNotNull($this->album->refresh()->trashed_at);
        $this->assertSame(0, $this->account->refresh()->bytes_originals);
    }

    public function test_a_rejected_file_does_not_take_the_name_of_a_restored_photo(): void
    {
        $first = $this->uploaded('a.jpg', 1000);
        $broken = $this->uploaded('a.jpg', 2000);
        $broken->forceFill(['status' => PhotoStatus::Rejected])->save();

        $this->transitions->restore($this->album, [$first->id]);

        $this->assertSame('a.jpg', $first->refresh()->original_name);
    }

    public function test_a_restored_replaced_photo_does_not_share_a_name_with_the_new_one(): void
    {
        // Antras tuo pačiu vardu pakeičia pirmą (D-128), trečias – antrą.
        [$first, $second, $third] = [$this->uploaded('a.jpg', 1000), $this->uploaded('a.jpg', 2000), $this->uploaded('a.jpg', 3000)];

        $this->assertSame(2, $this->transitions->restore($this->album, [$first->id, $second->id]));

        $this->assertSame('a.jpg', $third->refresh()->original_name);
        $this->assertEqualsCanonicalizing(['a (2).jpg', 'a (3).jpg'], [$first->refresh()->original_name, $second->refresh()->original_name]);

        $names = [];
        foreach (app(ZipPlanner::class)->plan($this->album->refresh()) as $part) {
            foreach ($part->files as $file) {
                $names[] = $file->name;
            }
        }

        $this->assertCount(3, array_unique($names));
    }
}
