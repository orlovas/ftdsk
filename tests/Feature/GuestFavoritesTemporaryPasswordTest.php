<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Jobs\SendGuestListSubmitted;
use App\Models\Guest;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Širdelės su laikinu slaptažodžiu (D-139 patikslinimas, docs/favorites.md): žymėti galima, nes žymos failų neatveria;
 * atsisiuntimas laikinu slaptažodžiu liko uždraustas, o pasibaigus galiojimui galerija uždaryta ir žymų nepriima.
 */
class GuestFavoritesTemporaryPasswordTest extends TestCase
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
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas'])->assertRedirect();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_a_guest_with_the_temporary_password_marks_photos(): void
    {
        $this->identify('ona@example.test')->assertOk()->assertJsonPath('guest.email', 'ona@example.test');
        $this->mark($this->first)->assertOk()->assertJsonPath('marked', true)->assertJsonPath('count', 1);
        $this->mark($this->second)->assertOk()->assertJsonPath('count', 2);
        $this->unmark($this->first)->assertOk()->assertJsonPath('marked', false)->assertJsonPath('count', 1);

        $this->state()->assertOk()->assertJsonPath('marks', [$this->second->id]);
    }

    public function test_a_list_with_a_limit_is_submitted_with_the_temporary_password(): void
    {
        Queue::fake();
        $this->identify('ona@example.test')->assertOk();
        Guest::query()->sole()->forceFill(['pick_limit' => 1])->save();
        $this->mark($this->first)->assertOk();

        $this->postJson($this->route('favorites.submit'))->assertOk()->assertJsonPath('list.submitted', true);

        Queue::assertPushed(SendGuestListSubmitted::class);
    }

    public function test_the_gallery_pages_get_the_favorites_addresses_with_the_temporary_password(): void
    {
        $isConfig = fn ($favorites) => is_array($favorites) && $favorites['urls']['state'] === $this->route('favorites');

        $this->get($this->urlOf($this->album))->assertOk()->assertViewHas('favorites', $isConfig);
        $this->get($this->photoUrlOf($this->first))->assertOk()->assertViewHas('favorites', $isConfig);
    }

    public function test_marks_open_no_download_with_the_temporary_password(): void
    {
        $this->identify('ona@example.test')->assertOk();
        $this->mark($this->first)->assertOk();
        $address = ['photographer' => 'jonas', 'gallery' => $this->album->slug];
        $none = str_repeat('0', 26);

        $this->get($this->downloadUrlOf($this->first))->assertForbidden();
        $this->getJson($this->downloadUrlOf($this->first))->assertForbidden()->assertJsonMissingPath('url');
        $this->get(route('gallery.photo.web', $address + ['photo' => $this->first->id]))->assertForbidden();
        $this->get(route('gallery.zip', $address))->assertForbidden();
        $this->get(route('gallery.zip.download', $address + ['part' => $none]))->assertForbidden();
        $this->getJson(route('gallery.raw.files', $address))->assertForbidden();
        $this->getJson(route('gallery.raw.download', $address + ['raw' => $none]))->assertForbidden();

        $this->assertSame(0, $this->originals->downloadUrlsIssued);
        $this->assertSame(0, DB::table('guest_downloads')->count());
    }

    public function test_an_expired_temporary_password_takes_no_marks(): void
    {
        $this->identify('ona@example.test')->assertOk();
        $this->mark($this->first)->assertOk();

        $this->travel(25)->hours();

        $this->state()->assertForbidden()->assertJsonPath('error', 'favorites_unavailable');
        $this->identify('petras@example.test')->assertForbidden()->assertJsonPath('error', 'favorites_unavailable');
        $this->mark($this->second)->assertForbidden()->assertJsonPath('error', 'favorites_unavailable');
        $this->unmark($this->first)->assertForbidden()->assertJsonPath('error', 'favorites_unavailable');
        $this->postJson($this->route('favorites.submit'))->assertForbidden()->assertJsonPath('error', 'favorites_unavailable');

        $this->assertSame(1, Guest::query()->count());
        $this->assertSame(1, DB::table('guest_marks')->count());
    }

    public function test_a_new_temporary_password_asks_the_guest_for_it_again_before_marking(): void
    {
        $this->identify('ona@example.test')->assertOk();
        $this->album->forceFill(['temp_password_hash' => Hash::make('naujas')])->save();

        $this->mark($this->first)->assertForbidden()->assertJsonPath('error', 'favorites_unavailable');

        $this->assertSame(0, DB::table('guest_marks')->count());
    }

    public function test_a_guest_id_sent_by_the_browser_opens_no_other_list_with_the_temporary_password(): void
    {
        $this->identify('ona@example.test');
        $this->mark($this->first);
        $other = Guest::query()->sole();

        $this->flushSession();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);
        $this->identify('petras@example.test');

        $this->getJson($this->route('favorites').'?guest='.$other->id.'&guest_id='.$other->id)
            ->assertOk()->assertJsonPath('guest.email', 'petras@example.test')->assertJsonPath('marks', []);
        $this->deleteJson($this->route('favorites.unmark', $this->first), ['guest_id' => $other->id])->assertOk();

        $this->assertSame(1, $other->marked()->count());
    }

    private function route(string $name, ?Photo $photo = null): string
    {
        return route('gallery.'.$name, ['photographer' => 'jonas', 'gallery' => $this->album->slug]
            + ($photo === null ? [] : ['photo' => $photo->id]));
    }

    /**
     * @return TestResponse<Response>
     */
    private function state(): TestResponse
    {
        return $this->getJson($this->route('favorites'));
    }

    /**
     * @return TestResponse<Response>
     */
    private function identify(string $email): TestResponse
    {
        return $this->postJson($this->route('favorites.guest'), ['email' => $email]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function mark(Photo $photo): TestResponse
    {
        return $this->putJson($this->route('favorites.mark', $photo));
    }

    /**
     * @return TestResponse<Response>
     */
    private function unmark(Photo $photo): TestResponse
    {
        return $this->deleteJson($this->route('favorites.unmark', $photo));
    }
}
