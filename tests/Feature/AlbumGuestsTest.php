<?php

namespace Tests\Feature;

use App\Enums\GuestEmailAsk;
use App\Models\Guest;
use App\Models\Photo;
use App\Services\GuestMarks;
use App\Services\PhotoTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Kabineto puslapis „Svečiai“ (D-282, F1, F2, F6): kas ką pažymėjo, atrankos prašymas, „Leisti keisti“, trynimas.
 */
class AlbumGuestsTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    private Guest $guest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->ready('IMG_1.jpg');
        $this->guest = $this->album->guests()->create(['email' => 'ona@example.test']);
        app(GuestMarks::class)->mark($this->guest, $this->photo->id);
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_the_photographer_sees_who_marked_what(): void
    {
        $this->page()->assertOk()
            ->assertSee('ona@example.test')
            ->assertSee(__('guests.unverified'))
            ->assertSee('IMG_1.jpg')
            ->assertDontSee(__('guests.submitted', ['when' => '']));
    }

    public function test_deleted_photos_of_a_list_are_counted(): void
    {
        app(PhotoTransitions::class)->delete($this->album, [$this->photo->id]);

        $this->page()->assertSee(__('guests.deleted', ['count' => 1]))->assertDontSee('IMG_1.jpg');
    }

    public function test_a_failed_replacement_is_not_listed(): void
    {
        app(PhotoTransitions::class)->reject($this->accepted('IMG_1.jpg'), 'ne nuotrauka');

        $this->page()->assertSee(__('guests.marked', ['count' => 0]))->assertDontSee('IMG_1.jpg');
    }

    public function test_a_selection_is_requested_from_an_address(): void
    {
        $this->send('app.albums.guests.store', ['email' => ' Petras@Example.test', 'pick_limit' => 30, 'instruction' => 'Albumui'])
            ->assertRedirect(route('app.albums.guests', ['album' => $this->album->id]));
        // Tas pats adresas – tas pats sąrašas (F1): keičiamas N, naujo svečio neatsiranda.
        $this->send('app.albums.guests.store', ['email' => 'ona@example.test', 'pick_limit' => 5])->assertSessionHasNoErrors();

        $this->assertSame(2, Guest::query()->count());
        $new = Guest::query()->where('email', 'petras@example.test')->sole();
        $this->assertSame([30, 'Albumui'], [$new->pick_limit, $new->instruction]);
        $this->assertSame(5, $this->guest->refresh()->pick_limit);
        $this->assertSame(1, $this->guest->marked()->count());
    }

    public function test_a_wrong_request_stores_nothing(): void
    {
        foreach ([['email' => 'ona', 'pick_limit' => 5], ['email' => 'petras@example.test', 'pick_limit' => 0],
            ['email' => 'petras@example.test', 'pick_limit' => 100000],
            ['email' => 'petras@example.test', 'pick_limit' => 5, 'instruction' => str_repeat('a', 501)]] as $input) {
            $this->send('app.albums.guests.store', $input)->assertSessionHasErrors();
        }

        $this->assertSame(1, Guest::query()->count());
    }

    public function test_the_photographer_chooses_when_the_address_is_asked(): void
    {
        $this->send('app.albums.guests.ask', ['ask' => 'entry'])->assertSessionHasNoErrors();
        $this->assertSame(GuestEmailAsk::Entry, $this->album->refresh()->guest_email_ask);

        $this->send('app.albums.guests.ask', ['ask' => 'never'])->assertSessionHasErrors('ask');
    }

    public function test_a_submitted_list_is_opened_again(): void
    {
        $this->guest->forceFill(['pick_limit' => 5])->save();
        app(GuestMarks::class)->submit($this->guest);
        $this->page()->assertSee(__('guests.reopen'));

        $this->send('app.albums.guests.reopen', [], $this->guest->id)->assertRedirect();

        $this->assertNull($this->guest->refresh()->submitted_at);
        $this->assertNotNull($this->guest->reopened_at);
    }

    public function test_a_guest_is_deleted_with_the_marks(): void
    {
        $this->send('app.albums.guests.delete', [], $this->guest->id)->assertRedirect();

        $this->assertSame(0, Guest::query()->count());
        $this->assertDatabaseCount('guest_marks', 0);
    }

    public function test_a_guest_of_another_gallery_is_not_reached_by_id(): void
    {
        $mine = $this->publishedAlbum('Krikštynos');
        $address = ['album' => $mine->id, 'guest' => $this->guest->id];

        foreach (['app.albums.guests.reopen', 'app.albums.guests.delete'] as $name) {
            $this->asDevice($this->ownerDevice)->post(route($name, $address))->assertNotFound();
        }

        $this->assertSame(1, Guest::query()->count());
    }

    public function test_another_photographer_sees_nothing(): void
    {
        $other = $this->signIn();

        $this->asDevice($other)->get(route('app.albums.guests', ['album' => $this->album->id]))->assertNotFound();
        $this->asDevice($other)->post(route('app.albums.guests.delete', ['album' => $this->album->id, 'guest' => $this->guest->id]))
            ->assertNotFound();

        $this->assertSame(1, Guest::query()->count());
    }

    public function test_the_album_page_links_to_the_guests(): void
    {
        $this->asDevice($this->ownerDevice)->get(route('app.albums.show', ['album' => $this->album->id]))
            ->assertSee(route('app.albums.guests', ['album' => $this->album->id]));
    }

    /**
     * @return TestResponse<Response>
     */
    private function page(): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->get(route('app.albums.guests', ['album' => $this->album->id]));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function send(string $name, array $input = [], ?string $guest = null): TestResponse
    {
        return $this->asDevice($this->ownerDevice)
            ->post(route($name, ['album' => $this->album->id] + ($guest === null ? [] : ['guest' => $guest])), $input);
    }
}
