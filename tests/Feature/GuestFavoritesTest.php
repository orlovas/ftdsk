<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Album;
use App\Models\Guest;
use App\Models\Photo;
use App\Services\AlbumTrash;
use App\Services\PhotoTransitions;
use App\Services\TrashPurger;
use App\Storage\ArchiveStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeArchiveStore;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Svečio širdelės (D-282, F1, F4, F6; docs/favorites.md): svečią atpažįsta tik sesija, mato ir keičia tik savo.
 */
class GuestFavoritesTest extends TestCase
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

    public function test_a_guest_names_an_address_and_marks_photos(): void
    {
        $this->state()->assertOk()->assertExactJson(['guest' => null, 'ask' => 'action', 'marks' => [], 'list' => null]);

        $this->identify('  Ona@Example.TEST ')->assertOk()->assertJsonPath('guest.email', 'ona@example.test');
        $this->mark($this->first)->assertOk()->assertJsonPath('marked', true)->assertJsonPath('count', 1);
        $this->mark($this->first)->assertOk()->assertJsonPath('count', 1);
        $this->mark($this->second)->assertOk()->assertJsonPath('count', 2);
        $this->unmark($this->first)->assertOk()->assertJsonPath('marked', false)->assertJsonPath('count', 1);

        $this->state()->assertOk()->assertJsonPath('marks', [$this->second->id]);
        $this->assertSame(1, Guest::query()->count());
    }

    public function test_the_same_address_finds_the_same_list_from_another_browser(): void
    {
        $this->identify('ona@example.test');
        $this->mark($this->first);

        $this->flushSession();

        $this->state()->assertJsonPath('guest', null)->assertJsonPath('marks', []);
        $this->identify('ona@example.test')->assertJsonPath('marks', [$this->first->id]);
        $this->assertSame(1, Guest::query()->count());
    }

    public function test_an_unnamed_guest_marks_nothing(): void
    {
        $this->mark($this->first)->assertForbidden()->assertJsonPath('error', 'email_required');
        $this->unmark($this->first)->assertForbidden()->assertJsonPath('error', 'email_required');

        $this->assertNothingStored();
    }

    public function test_a_guest_id_sent_by_the_browser_opens_no_other_list(): void
    {
        $this->identify('ona@example.test');
        $this->mark($this->first);
        $other = Guest::query()->sole();

        $this->flushSession();
        $this->identify('petras@example.test');

        $this->getJson($this->route('favorites').'?guest='.$other->id.'&guest_id='.$other->id)
            ->assertOk()->assertJsonPath('guest.email', 'petras@example.test')->assertJsonPath('marks', []);
        $this->deleteJson($this->route('favorites.unmark', $this->first), ['guest_id' => $other->id])->assertOk();

        $this->assertSame(1, $other->marked()->count());
    }

    public function test_the_session_of_one_gallery_names_nobody_in_another(): void
    {
        $this->identify('ona@example.test');
        $other = $this->publishedAlbum('Krikštynos');

        $this->getJson($this->route('favorites', null, $other))->assertOk()->assertJsonPath('guest', null);
        $this->putJson($this->route('favorites.mark', $this->first, $other))
            ->assertForbidden()->assertJsonPath('error', 'email_required');

        // Vardu pasivadinus ir ten, svetimos galerijos nuotraukos pažymėti negalima.
        $this->postJson($this->route('favorites.guest', null, $other), ['email' => 'ona@example.test'])->assertOk();
        $this->putJson($this->route('favorites.mark', $this->first, $other))->assertNotFound();

        $this->assertSame(0, DB::table('guest_marks')->count());
    }

    public function test_only_a_photo_the_guest_can_see_is_marked(): void
    {
        $this->identify('ona@example.test');
        $processing = $this->accepted('c.jpg');
        app(PhotoTransitions::class)->delete($this->album, [$this->second->id]);

        $this->mark($processing)->assertNotFound();
        $this->mark($this->second)->assertNotFound();

        $this->assertSame(0, DB::table('guest_marks')->count());
    }

    public function test_a_closed_gallery_takes_nothing(): void
    {
        $this->access(AccessMode::Closed);

        $this->assertRefused();
    }

    public function test_a_password_gallery_takes_marks_only_after_the_password(): void
    {
        $this->access(AccessMode::Password, ['password_hash' => Hash::make('slaptas')]);
        $this->assertRefused();

        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);

        $this->identify('ona@example.test')->assertOk();
        $this->mark($this->first)->assertOk();
    }

    public function test_the_temporary_password_shows_photos_but_takes_no_marks(): void
    {
        $this->access(AccessMode::Temporary, ['temp_password_hash' => Hash::make('laikinas'), 'temp_password_expires_at' => now()->addDay()]);
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);

        $this->assertRefused();
    }

    public function test_a_blocked_gallery_takes_nothing(): void
    {
        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'x'])->save();

        $this->identify('ona@example.test')->assertStatus(451);
        $this->mark($this->first)->assertStatus(451);

        $this->assertNothingStored();
    }

    public function test_a_wrong_address_is_refused(): void
    {
        foreach (['', 'ona', 'ona@example', str_repeat('a', 250).'@example.test'] as $email) {
            $this->identify($email)->assertStatus(422)->assertJsonPath('error', 'invalid_email');
        }

        $this->assertNothingStored();
    }

    public function test_every_guest_request_is_rate_limited(): void
    {
        config(['ftdsk.rate_limits.guest_favorites_per_minute' => 2]);

        $this->state()->assertOk();
        $this->mark($this->first)->assertForbidden();
        $this->unmark($this->first)->assertTooManyRequests();
    }

    public function test_naming_an_address_has_a_stricter_limit(): void
    {
        config(['ftdsk.rate_limits.guest_identify_per_minute' => 1]);

        $this->identify('ona@example.test')->assertOk();
        $this->identify('petras@example.test')->assertTooManyRequests();

        $this->assertSame(1, Guest::query()->count());
    }

    public function test_a_gallery_holds_a_limited_number_of_guests(): void
    {
        config(['ftdsk.favorites.max_guests_per_album' => 1]);
        $this->identify('ona@example.test')->assertOk();
        $this->flushSession();

        $this->identify('petras@example.test')->assertForbidden()->assertJsonPath('error', 'guests_full');
        $this->identify('ona@example.test')->assertOk();

        $this->assertSame(1, Guest::query()->count());
    }

    public function test_a_mark_moves_to_the_replacing_file(): void
    {
        $this->identify('ona@example.test');
        $this->mark($this->first);

        $replacement = $this->ready('a.jpg');

        $this->state()->assertJsonPath('marks', [$replacement->id]);
    }

    public function test_a_replacement_still_processing_keeps_its_place_but_is_not_shown(): void
    {
        $this->identify('ona@example.test');
        $this->mark($this->first);

        $replacement = $this->accepted('a.jpg');
        $this->state()->assertJsonPath('marks', []);
        $this->mark($this->second)->assertJsonPath('count', 2);

        $this->processed($replacement);
        $this->state()->assertJsonPath('marks', [$this->second->id, $replacement->id]);
    }

    public function test_a_rejected_replacement_takes_no_place(): void
    {
        $this->identify('ona@example.test');
        $this->mark($this->first);

        app(PhotoTransitions::class)->reject($this->accepted('a.jpg'), 'ne nuotrauka');

        $this->mark($this->second)->assertJsonPath('count', 1);
    }

    public function test_new_addresses_from_one_network_are_limited_per_hour(): void
    {
        config(['ftdsk.rate_limits.new_guests_per_hour' => 1]);
        $this->identify('ona@example.test')->assertOk();

        $this->identify('petras@example.test')->assertTooManyRequests()->assertJsonPath('error', 'rate_limited');
        // Jau esantis adresas į šią ribą neįeina.
        $this->identify('ona@example.test')->assertOk();

        $this->assertSame(1, Guest::query()->count());
    }

    public function test_a_deleted_photo_leaves_the_list_and_returns_with_the_restore(): void
    {
        $this->identify('ona@example.test');
        $this->mark($this->first);

        app(PhotoTransitions::class)->delete($this->album, [$this->first->id]);
        $this->state()->assertJsonPath('marks', []);

        app(PhotoTransitions::class)->restore($this->album, [$this->first->id]);
        $this->state()->assertJsonPath('marks', [$this->first->id]);
    }

    public function test_guests_are_erased_together_with_the_gallery(): void
    {
        // Kaip TrashPurgeTest: CI .env nurodo antrą saugyklą, o testas į tikrą neina.
        $this->app->instance(ArchiveStore::class, new FakeArchiveStore);
        config(['ftdsk.archive.host' => 'archive.test']);

        $this->identify('ona@example.test');
        $this->mark($this->first);

        app(AlbumTrash::class)->trash($this->album);
        $this->state()->assertNotFound();
        $this->assertSame(1, Guest::query()->count());

        $this->travel((int) config('ftdsk.trash.days') + 1)->days();
        app(TrashPurger::class)->purge();

        $this->assertNothingStored();
    }

    public function test_the_gallery_page_gets_the_addresses_only_where_marks_are_taken(): void
    {
        $this->get($this->urlOf($this->album))->assertViewHas('favorites', fn ($favorites) => is_array($favorites)
            && $favorites['urls']['state'] === $this->route('favorites'));

        $this->access(AccessMode::Temporary, ['temp_password_hash' => Hash::make('laikinas'), 'temp_password_expires_at' => now()->addDay()]);
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);

        $this->get($this->urlOf($this->album))->assertOk()->assertViewHas('favorites', fn ($favorites) => $favorites === null);
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function access(AccessMode $mode, array $columns = []): void
    {
        $this->album->forceFill(['access_mode' => $mode] + $columns)->save();
    }

    private function assertRefused(): void
    {
        $this->identify('ona@example.test')->assertForbidden()->assertJsonPath('error', 'favorites_unavailable');
        $this->state()->assertForbidden();
        $this->mark($this->first)->assertForbidden();
        $this->unmark($this->first)->assertForbidden();

        $this->assertNothingStored();
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, Guest::query()->count());
        $this->assertSame(0, DB::table('guest_marks')->count());
    }

    private function route(string $name, ?Photo $photo = null, ?Album $album = null): string
    {
        return route('gallery.'.$name, ['photographer' => 'jonas', 'gallery' => ($album ?? $this->album)->slug]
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
