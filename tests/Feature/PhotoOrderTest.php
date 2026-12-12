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

    public function test_the_delete_page_shows_the_chosen_order(): void
    {
        $b = $this->takenAt($this->ready('b.jpg'), '2026-06-14 12:00:00');
        $a = $this->takenAt($this->ready('a.jpg'), '2026-06-14 18:00:00');
        $this->album->forceFill(['sort_mode' => 'name'])->save();

        $this->asDevice($this->ownerDevice)->get(route('app.albums.photos', ['album' => $this->album->id]))
            ->assertOk()->assertSeeInOrder([$a->id, $b->id]);
    }

    public function test_the_delete_page_shows_folders_as_the_gallery_does(): void
    {
        $b = $this->takenAt($this->ready('B/1.jpg'), '2026-06-14 12:00:00');
        $a = $this->takenAt($this->ready('A/2.jpg'), '2026-06-14 18:00:00');
        $this->album->forceFill(['section_order' => ['A', 'B']])->save();

        $this->asDevice($this->ownerDevice)->get(route('app.albums.photos', ['album' => $this->album->id]))
            ->assertOk()->assertSeeInOrder([$a->id, $b->id]);
    }

    public function test_moving_photos_makes_the_order_manual_and_later_uploads_go_to_the_end(): void
    {
        $a = $this->ready('a.jpg');
        $b = $this->ready('b.jpg');
        $c = $this->ready('c.jpg');
        $move = route('app.albums.order.photos', ['album' => $this->album->id]);
        $touched = $a->refresh()->updated_at;
        $this->travel(5)->minutes();

        $this->asDevice($this->ownerDevice)->post($move, ['photos' => [$c->id], 'to' => 'start'])->assertSessionHasNoErrors();
        $this->assertSame('manual', $this->album->refresh()->sort_mode);
        $this->assertGridOrder($c, $a, $b);
        $this->assertTrue($a->refresh()->updated_at->equalTo($touched));

        $this->asDevice($this->ownerDevice)->post($move, ['photos' => [$b->id], 'to' => 'before', 'before' => $a->id])->assertSessionHasNoErrors();
        $this->assertGridOrder($c, $b, $a);

        $late = $this->ready('0.jpg');
        $this->assertGridOrder($c, $b, $a, $late);

        $this->asDevice($this->ownerDevice)->post($move, ['photos' => [$c->id], 'to' => 'end'])->assertSessionHasNoErrors();
        $this->assertGridOrder($b, $a, $late, $c);

        $this->asDevice($this->ownerDevice)->post($move, ['photos' => [], 'to' => 'start'])->assertSessionHasErrors('photos');
        $this->asDevice($this->ownerDevice)->post($move, ['photos' => [$a->id], 'to' => 'before', 'before' => $a->id])->assertSessionHasErrors('photos');
    }

    public function test_a_replaced_file_keeps_the_place_of_the_old_one(): void
    {
        $a = $this->ready('a.jpg');
        $b = $this->ready('b.jpg');
        $this->asDevice($this->ownerDevice)->post(route('app.albums.order.photos', ['album' => $this->album->id]), ['photos' => [$b->id], 'to' => 'start']);

        $again = $this->ready('a.jpg');

        $this->assertSame($a->refresh()->position, $again->refresh()->position);
        $this->assertGridOrder($b, $again);
    }

    public function test_sections_move_up_and_down(): void
    {
        $first = $this->ready('A/a.jpg');
        $second = $this->ready('B/b.jpg');
        $move = route('app.albums.order.sections', ['album' => $this->album->id]);

        $this->asDevice($this->ownerDevice)->post($move, ['section' => 'B', 'direction' => 'up'])->assertSessionHasNoErrors();

        $this->assertSame(['B', 'A'], $this->album->refresh()->section_order);
        $this->assertGridOrder($second, $first);
        $this->asDevice($this->ownerDevice)->get(route('app.albums.order', ['album' => $this->album->id]))->assertOk()->assertSeeInOrder(['value="B"', 'value="A"'], false);
        $this->asDevice($this->ownerDevice)->post($move, ['section' => 'C', 'direction' => 'up'])->assertSessionHasErrors('section');
    }

    public function test_folders_one_and_zero_one_are_two_sections_that_both_move(): void
    {
        $this->ready('1/a.jpg');
        $this->ready('01/b.jpg');
        $move = route('app.albums.order.sections', ['album' => $this->album->id]);

        $this->asDevice($this->ownerDevice)->post($move, ['section' => '1', 'direction' => 'up'])->assertSessionHasNoErrors();
        $this->assertSame(['1', '01'], $this->album->refresh()->section_order);

        $this->asDevice($this->ownerDevice)->post($move, ['section' => '1', 'direction' => 'down'])->assertSessionHasNoErrors();
        $this->assertSame(['01', '1'], $this->album->refresh()->section_order);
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
