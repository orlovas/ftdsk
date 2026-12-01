<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Models\Photo;
use App\Storage\PreviewStore;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 4 (4e-3a): viršelio pasirinkimas kabinete ir jo rodymas svečiui (D-121).
 */
class AlbumCoverTest extends TestCase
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

    // ------------------------------------------------------------ kabinetas

    public function test_the_screen_offers_only_photos_guests_see_with_the_first_one_marked(): void
    {
        $processing = $this->withPreviews($this->accepted('apdorojama.jpg'));

        $response = $this->asDevice($this->ownerDevice)->get($this->screen())
            ->assertOk()
            ->assertSee(__('ftdsk.cover.state.default'))
            ->assertSee('value="'.$this->first->id.'" aria-pressed="true"', false)
            ->assertSee('value="'.$this->second->id.'" aria-pressed="false"', false)
            ->assertDontSee($processing->id)
            ->assertDontSee(__('ftdsk.cover.reset'));

        $this->assertSame(1, substr_count($response->getContent(), 'class="pick__mark"'));
    }

    public function test_the_album_screen_links_to_the_cover_screen(): void
    {
        $this->asDevice($this->ownerDevice)->get(route('app.albums.show', ['album' => $this->album->id]))
            ->assertSee('href="'.$this->screen().'"', false)
            ->assertSee(__('ftdsk.cover.link'));
    }

    public function test_an_album_without_ready_photos_says_when_a_cover_can_be_chosen(): void
    {
        $empty = $this->publishedAlbum('Krikštynos');

        $this->asDevice($this->ownerDevice)->get(route('app.albums.cover', ['album' => $empty->id]))
            ->assertOk()
            ->assertSee(__('ftdsk.cover.empty'))
            ->assertDontSee('class="pick"', false);
    }

    public function test_a_choice_is_kept_and_not_offered_for_reset_while_nothing_is_visible(): void
    {
        $this->choose($this->second->id);

        $this->accepted('a.jpg');
        $again = $this->accepted('b.jpg');

        $this->asDevice($this->ownerDevice)->get($this->screen())
            ->assertOk()
            ->assertSee(__('ftdsk.cover.empty_chosen'))
            ->assertDontSee(__('ftdsk.cover.reset'))
            ->assertDontSee('class="pick"', false);
        $this->assertSame($again->id, $this->chosen());
    }

    // ------------------------------------------------------------ pasirinkimas ir galerija

    public function test_without_a_choice_the_cover_is_the_first_photo_guests_see(): void
    {
        $this->first->previews()->where('variant', 'view')->delete();

        $this->assertNull($this->chosen());
        $this->assertCover($this->second);
    }

    public function test_the_chosen_photo_is_the_cover_and_the_grid_keeps_its_order(): void
    {
        $this->choose($this->second->id)->assertRedirect($this->screen())->assertSessionHas('cover_saved');

        $this->assertCover($this->second);
        $this->get($this->urlOf($this->album))->assertSeeInOrder([
            $this->urlFor($this->first, 'thumb'),
            $this->urlFor($this->second, 'thumb'),
        ], false);
        $this->get($this->photoUrlOf($this->first))->assertSee('1 / 2');

        $this->asDevice($this->ownerDevice)->get($this->screen())
            ->assertSee(__('ftdsk.cover.state.chosen'))
            ->assertSee(__('ftdsk.cover.reset'))
            ->assertSee('value="'.$this->second->id.'" aria-pressed="true"', false);
    }

    public function test_going_back_to_the_default_shows_the_first_photo_again(): void
    {
        $this->choose($this->second->id);
        $this->choose('')->assertSessionHasNoErrors()->assertRedirect($this->screen());

        $this->assertNull($this->chosen());
        $this->assertCover($this->first);
    }

    public function test_a_photo_guests_do_not_see_cannot_be_chosen(): void
    {
        $this->choose($this->second->id);

        $other = $this->publishedAlbum('Krikštynos');
        $mine = $this->album;
        $this->album = $other;
        $elsewhere = $this->ready('kitas.jpg');
        $this->album = $mine;

        $uploading = $this->withPreviews($this->transitions->startUpload($this->album, new DeclaredFile('keliama.jpg', 1000), now()->addHour()));
        $processing = $this->withPreviews($this->accepted('apdorojama.jpg'));
        $failed = $this->withPreviews($this->transitions->failProcessing($this->accepted('failed.jpg'), 'sugadintas failas'));
        $replaced = $this->ready('c.jpg');
        $this->accepted('c.jpg');
        $withoutThumb = $this->ready('be-thumb.jpg');
        $withoutThumb->previews()->where('variant', 'thumb')->delete();
        $withoutView = $this->ready('be-view.jpg');
        $withoutView->previews()->where('variant', 'view')->delete();
        $withoutSize = $this->ready('be-dydzio.jpg');
        $withoutSize->forceFill(['width' => null])->save();

        $refused = [
            $elsewhere->id, $uploading->id, $processing->id, $failed->id, $replaced->id, $withoutThumb->id,
            $withoutView->id, $withoutSize->id, str_repeat('0', 26), strtoupper($this->first->id), 'ne-ulid',
        ];

        foreach ($refused as $id) {
            $this->choose($id)->assertSessionHasErrors(['photo' => __('ftdsk.cover.invalid')]);
            $this->assertSame($this->second->id, $this->chosen(), $id);
        }

        // Be lauko ar su masyvu pasirinkimas irgi neištrinamas.
        $this->asDevice($this->ownerDevice)->post($this->action(), [])->assertSessionHasErrors('photo');
        $this->asDevice($this->ownerDevice)->post($this->action(), ['photo' => [$this->first->id]])->assertSessionHasErrors('photo');
        $this->assertSame($this->second->id, $this->chosen());
    }

    public function test_a_chosen_photo_that_stops_being_visible_gives_way_to_the_first_one_until_it_returns(): void
    {
        $this->choose($this->second->id);

        // Būsena, kurios dabartinė eiga neduoda: tikrinama, kad puslapis ją atlaiko.
        $this->second->forceFill(['status' => PhotoStatus::Failed])->save();

        $this->assertCover($this->first);
        $this->get($this->urlOf($this->album))->assertSee('1 nuotrauka')->assertDontSee($this->second->id);
        $this->asDevice($this->ownerDevice)->get($this->screen())
            ->assertSee(__('ftdsk.cover.state.waiting'))
            ->assertSee(__('ftdsk.cover.reset'))
            ->assertSee('value="'.$this->first->id.'" aria-pressed="true"', false);
        $this->assertSame($this->second->id, $this->chosen());

        $this->second->forceFill(['status' => PhotoStatus::Ready])->save();
        $this->assertCover($this->second);
    }

    public function test_a_chosen_photo_uploaded_again_under_the_same_name_stays_the_cover_once_processed(): void
    {
        $this->choose($this->second->id);

        $again = $this->accepted('b.jpg');

        $this->assertSame($again->id, $this->chosen());
        $this->assertCover($this->first);

        $again = $this->processed($again);

        $this->assertCover($again);
        // Naujoji versija eilės gale, o viršelis – vis tiek ji.
        $this->get($this->urlOf($this->album))->assertSeeInOrder([
            $this->urlFor($this->first, 'thumb'),
            $this->urlFor($again, 'thumb'),
        ], false);
    }

    public function test_the_choice_survives_a_failed_new_version_and_follows_the_next_one(): void
    {
        $this->choose($this->second->id);

        $this->transitions->failProcessing($this->accepted('b.jpg'), 'sugadintas failas');
        $this->assertCover($this->first);

        $third = $this->ready('b.jpg');

        $this->assertSame($third->id, $this->chosen());
        $this->assertCover($third);
    }

    public function test_replacing_another_photo_or_the_same_name_in_another_album_keeps_the_choice(): void
    {
        $this->choose($this->second->id);

        $this->accepted('a.jpg');

        $mine = $this->album;
        $this->album = $this->publishedAlbum('Krikštynos');
        $this->accepted('b.jpg');
        $this->album = $mine;

        $this->assertSame($this->second->id, $this->chosen());
        $this->assertCover($this->second);
    }

    // ------------------------------------------------------------ prieiga

    public function test_a_gallery_a_guest_cannot_view_gives_no_address_of_the_chosen_cover(): void
    {
        $this->choose($this->second->id);

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertForbidden());

        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertOk()->assertSee('name="password"', false));

        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $this->assertCover($this->second);
    }

    public function test_only_the_owner_chooses_the_cover(): void
    {
        $stranger = $this->signIn();

        $this->asDevice($stranger)->get($this->screen())->assertNotFound();
        $this->asDevice($stranger)->post($this->action(), ['photo' => $this->second->id])->assertNotFound();
        $this->asNewBrowser()->get($this->screen())->assertUnauthorized();
        $this->asNewBrowser()->post($this->action(), ['photo' => $this->second->id])->assertUnauthorized();

        $this->album->forceFill(['trashed_at' => now()])->save();
        $this->asDevice($this->ownerDevice)->post($this->action(), ['photo' => $this->second->id])->assertNotFound();

        $this->assertNull($this->chosen());
    }

    private function screen(): string
    {
        return route('app.albums.cover', ['album' => $this->album->id]);
    }

    private function action(): string
    {
        return route('app.albums.cover.update', ['album' => $this->album->id]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function choose(string $photo): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->from($this->screen())->post($this->action(), ['photo' => $photo]);
    }

    private function chosen(): ?string
    {
        return Album::query()->findOrFail($this->album->id)->cover_photo_id;
    }

    private function urlFor(Photo $photo, string $variant): string
    {
        return app(PreviewStore::class)->url($this->keyOf($photo, $variant));
    }

    private function assertCover(Photo $photo): void
    {
        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('<img class="cover__image" src="'.$this->urlFor($photo, 'view').'"', false);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertNoPreviews(TestResponse $response): void
    {
        $this->assertStringNotContainsString(
            'p/'.$this->album->id.'/',
            $response->getContent().' '.$response->headers->get('Location'),
        );
    }
}
