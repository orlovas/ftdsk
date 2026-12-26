<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Services\AlbumSections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Pažymėtų nuotraukų perkėlimas į kitą skyrių ir „Atkurti“. Kur perkelta nuotrauka rodoma – PhotoSectionTest.
 */
class AlbumPhotoSectionTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $a;

    private Photo $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->a = $this->ready('Ceremonija/a.jpg');
        $this->b = $this->ready('Pobūvis/b.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    #[TestWith(['Pobūvis', 'Pobūvis'])]
    #[TestWith(['  pobūvis ', 'Pobūvis'])]
    #[TestWith(['Šokiai', 'Šokiai'])]
    #[TestWith(['', ''])]
    public function test_the_photo_moves_and_the_undo_puts_everything_back(string $asked, string $section): void
    {
        $before = $this->a->fresh()?->only(['original_name', 'section', 'position']);

        $moved = $this->move([$this->a, $this->b], $asked)->assertOk();
        $this->assertSame([$section, $section], [$this->a->refresh()->sectionName(), $this->b->refresh()->sectionName()]);
        $moved->assertJsonPath('moved', $section === 'Pobūvis' ? 1 : 2)->assertJsonPath('total', 2)->assertJsonPath('sections', [$section => 2]);

        $this->undo($moved->json('undo'))->assertOk()->assertJsonPath('sections', ['Ceremonija' => 1, 'Pobūvis' => 1]);
        $this->assertSame($before, $this->a->fresh()?->only(['original_name', 'section', 'position']));
        // Be savos tvarkos skyriai ir toliau rikiuojami patys.
        $this->assertNull($this->album->refresh()->section_order);
    }

    public function test_a_new_section_goes_last_and_an_existing_one_keeps_its_place(): void
    {
        $sections = app(AlbumSections::class);
        $this->album->forceFill(['section_order' => ['Pobūvis', 'Ceremonija']])->save();

        $this->move([$this->a], 'Apeigos')->assertOk();
        $this->assertSame(['Pobūvis', 'Ceremonija', 'Apeigos'], $sections->names($this->album->refresh()));

        $this->move([$this->b], 'Ceremonija')->assertOk();
        $this->assertSame(['Pobūvis', 'Ceremonija', 'Apeigos'], $sections->names($this->album->refresh()));
    }

    public function test_in_the_manual_order_the_photo_goes_to_the_end_and_the_undo_returns_its_place(): void
    {
        $first = $this->ready('Pobūvis/0.jpg');
        $this->asDevice($this->ownerDevice)->post(route('app.albums.order.photos', ['album' => $this->album->id]), ['photos' => [$this->b->id], 'to' => 'end']);
        $place = $this->a->refresh()->position;
        $this->assertNotNull($place);

        $moved = $this->move([$this->a], 'Pobūvis');
        $this->get($this->urlOf($this->album))->assertSeeInOrder(['id="'.$first->id.'"', 'id="'.$this->b->id.'"', 'id="'.$this->a->id.'"'], false);

        $this->undo($moved->json('undo'));
        $this->assertSame($place, $this->a->refresh()->position);
    }

    public function test_in_the_manual_order_several_photos_keep_their_order_after_everything_already_there(): void
    {
        $c = $this->ready('Ceremonija/c.jpg');
        $this->asDevice($this->ownerDevice)->post(route('app.albums.order.photos', ['album' => $this->album->id]), ['photos' => [$c->id], 'to' => 'start']);
        // Įkelta vėliau – dar be vietos.
        $late = $this->ready('Pobūvis/z.jpg');
        $touched = $late->refresh()->updated_at;
        $this->travel(5)->seconds();

        $moved = $this->move([$this->a, $c], 'Pobūvis');
        $this->get($this->urlOf($this->album))
            ->assertSeeInOrder(array_map(fn (Photo $photo) => 'id="'.$photo->id.'"', [$this->b, $late, $c, $this->a]), false);
        $this->assertTrue($late->refresh()->updated_at?->equalTo($touched));

        $this->undo($moved->json('undo'))->assertOk();
        $this->assertNull($late->refresh()->position);
        $this->get($this->urlOf($this->album))
            ->assertSeeInOrder(array_map(fn (Photo $photo) => 'id="'.$photo->id.'"', [$c, $this->a, $this->b, $late]), false);
    }

    public function test_an_undo_leaves_what_has_changed_since_and_expires(): void
    {
        $first = $this->move([$this->a], 'Pobūvis')->json('undo');
        $this->move([$this->a], 'Šokiai')->assertOk();

        $this->undo($first)->assertOk();
        $this->assertSame('Šokiai', $this->a->refresh()->sectionName());

        $second = $this->move([$this->a], 'Pobūvis')->json('undo');
        $this->travel(2 * (int) config('ftdsk.album_screen.undo_seconds') + 1)->seconds();
        $this->undo($second)->assertUnprocessable();
        $this->assertSame('Pobūvis', $this->a->refresh()->sectionName());
    }

    public function test_nothing_moves_when_one_photo_is_not_of_this_album_or_is_in_the_trash(): void
    {
        $this->b->forceFill(['deleted_at' => now()])->save();
        $foreign = $this->publishedAlbum('Kita');

        $this->move([$this->a, $this->b], 'Nauja')->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->postTo(route('app.albums.photos.section', ['album' => $foreign->id]), ['photos' => [$this->a->id], 'section' => 'Nauja'])->assertUnprocessable();

        $this->assertSame('Ceremonija', $this->a->refresh()->sectionName());
        $this->assertNull($this->album->refresh()->section_order);
    }

    #[TestWith(['a/b'])]
    #[TestWith(['..'])]
    #[TestWith(["a\u{0007}b"])]
    public function test_a_new_name_that_cannot_be_a_folder_is_refused(string $name): void
    {
        $this->move([$this->a], $name)->assertUnprocessable()
            ->assertJsonPath('errors.section.0', __('ftdsk.albums.screen.section_invalid', ['max' => AlbumSections::NAME_LENGTH]));
        $this->move([$this->a], str_repeat('ą', AlbumSections::NAME_LENGTH))->assertOk();
        $this->move([$this->a], str_repeat('ą', AlbumSections::NAME_LENGTH + 1))->assertUnprocessable();
    }

    public function test_moving_where_the_photo_already_is_changes_nothing(): void
    {
        $touched = $this->a->refresh()->updated_at;
        $this->travel(5)->minutes();

        $this->move([$this->a], 'Ceremonija')->assertOk()->assertJsonPath('moved', 0)->assertJsonPath('undo', null);
        $this->assertTrue($this->a->refresh()->updated_at?->equalTo($touched));

        // Perkėlus ZIP perstatomas tik albumui nurimus (Album::settled).
        $this->move([$this->a], 'Pobūvis')->assertOk();
        $this->assertFalse($this->a->refresh()->updated_at?->equalTo($touched));
    }

    public function test_the_undo_is_only_for_this_album_and_only_what_the_server_gave(): void
    {
        $undo = $this->move([$this->a], 'Pobūvis')->json('undo');
        $other = $this->publishedAlbum('Kita');

        $this->postTo(route('app.albums.photos.section.undo', ['album' => $other->id]), ['undo' => $undo])->assertUnprocessable();
        foreach (['', 'x', Crypt::encryptString('x'), Crypt::encrypt('x')] as $bad) {
            $this->undo($bad)->assertUnprocessable();
        }
        $this->assertSame('Pobūvis', $this->a->refresh()->sectionName());

        // Tuo tarpu ištrinta – lieka šiukšlinėje, kur buvo.
        $this->a->forceFill(['deleted_at' => now()])->save();
        $this->undo($undo)->assertOk();
        $this->assertSame('Pobūvis', $this->a->refresh()->sectionName());
    }

    public function test_the_screen_offers_every_section_but_the_open_one(): void
    {
        $offered = function (array $query): array {
            $html = (string) $this->asDevice($this->ownerDevice)->get(route('app.albums.photos', ['album' => $this->album->id] + $query))->assertOk()->getContent();
            preg_match_all('/data-album-section-to="([^"]*)"/', $html, $found);

            return $found[1];
        };

        $this->assertSame(['Ceremonija', 'Pobūvis', ''], $offered([]));
        $this->assertSame(['Pobūvis', ''], $offered(['section' => 'Ceremonija']));

        // Be skyrių – tik naujo skyriaus laukas.
        Photo::query()->update(['section' => '']);
        $this->assertSame([], $offered([]));
    }

    public function test_only_the_owner_moves_photos(): void
    {
        $stranger = $this->signIn();
        $url = route('app.albums.photos.section', ['album' => $this->album->id]);

        $this->asDevice($stranger)->postJson($url, ['photos' => [$this->a->id], 'section' => 'x'])->assertNotFound();
        $this->asNewBrowser();
        $this->postJson($url, ['photos' => [$this->a->id], 'section' => 'x'])->assertUnauthorized();
        $this->assertSame('Ceremonija', $this->a->refresh()->sectionName());
    }

    /**
     * @param  list<Photo>  $photos
     * @return TestResponse<Response>
     */
    private function move(array $photos, string $section): TestResponse
    {
        return $this->postTo(route('app.albums.photos.section', ['album' => $this->album->id]), ['photos' => array_column($photos, 'id'), 'section' => $section]);
    }

    /** @return TestResponse<Response> */
    private function undo(mixed $token): TestResponse
    {
        return $this->postTo(route('app.albums.photos.section.undo', ['album' => $this->album->id]), ['undo' => $token]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function postTo(string $url, array $data): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->postJson($url, $data);
    }
}
