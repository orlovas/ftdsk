<?php

namespace Tests\Feature;

use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * D-367: nuotraukų tvarka pagal fotografavimo laiką arba vardą.
 */
class PhotoOrderTest extends TestCase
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

    public function test_photos_go_by_shot_time_and_those_without_it_follow_by_natural_name_order(): void
    {
        $ten = $this->ready('IMG_10.jpg');
        $two = $this->ready('IMG_2.jpg');
        $later = $this->takenAt($this->ready('a.jpg'), '2026-06-14 18:00:00');
        $earlier = $this->takenAt($this->ready('z.jpg'), '2026-06-14 12:00:00');

        $this->assertGridOrder($earlier, $later, $two, $ten);
    }

    public function test_the_photographer_switches_to_the_order_by_name(): void
    {
        $b = $this->takenAt($this->ready('b.jpg'), '2026-06-14 12:00:00');
        $a = $this->takenAt($this->ready('a.jpg'), '2026-06-14 18:00:00');
        $page = route('app.albums.order', ['album' => $this->album->id]);

        $this->assertGridOrder($b, $a);

        $this->asDevice($this->ownerDevice)->get($page)->assertOk()->assertSee(__('ftdsk.albums.order.mode.name'));
        $this->asDevice($this->ownerDevice)->post($page, ['mode' => 'name'])->assertRedirect($page);

        $this->assertSame('name', $this->album->refresh()->sort_mode);
        $this->assertGridOrder($a, $b);

        $this->asDevice($this->ownerDevice)->post($page, ['mode' => 'random'])->assertSessionHasErrors('mode');
        $this->assertSame('name', $this->album->refresh()->sort_mode);
    }

    public function test_the_order_of_another_account_is_out_of_reach(): void
    {
        $other = $this->signIn();

        $this->asDevice($other)->post(route('app.albums.order', ['album' => $this->album->id]), ['mode' => 'name'])->assertNotFound();
        $this->assertSame('time', $this->album->refresh()->sort_mode);
    }

    private function takenAt(Photo $photo, string $time): Photo
    {
        $photo->forceFill(['taken_at' => $time])->save();

        return $photo;
    }

    private function assertGridOrder(Photo ...$photos): void
    {
        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSeeInOrder(array_map(fn (Photo $photo) => 'id="'.$photo->id.'"', $photos), false);
    }
}
