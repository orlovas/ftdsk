<?php

namespace Tests\Feature;

use App\Models\Guest;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Albumo ekrano veiksmai be perkrovimo (album-select.js): trynimas ir „Atkurti“ su JSON atsakymu. Formos be JS
 * elgseną tikrina PhotoDeleteTest ir TrashScreensTest.
 */
class AlbumActionsTest extends TestCase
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

    public function test_deleting_and_restoring_answer_with_the_new_numbers(): void
    {
        [$loose, $first, $second] = [$this->ready('a.jpg'), $this->ready('Ceremonija/b.jpg'), $this->ready('Ceremonija/c.jpg')];
        $guest = $this->guest([$loose, $first]);

        $this->delete_([$loose->id, $first->id])->assertOk()->assertJson([
            'deleted' => 2,
            'total' => 1,
            'sections' => ['Ceremonija' => 1],
            'guests' => [$guest->id => ['count' => 0, 'deleted' => 2]],
            'cover' => ['name' => 'c.jpg'],
        ]);
        $this->assertSame([true, true, false], $this->deleted($loose, $first, $second));

        $this->restore([$loose->id, $first->id])->assertOk()->assertJson([
            'restored' => 2,
            'total' => 3,
            'sections' => ['' => 1, 'Ceremonija' => 2],
            'guests' => [$guest->id => ['count' => 2, 'names' => 'a.jpg, b.jpg']],
        ]);
        $this->assertSame([false, false, false], $this->deleted($loose, $first, $second));
    }

    /** Skaičius mažesnis, nei prašyta – skriptas perkrauna puslapį. */
    public function test_a_photo_that_is_already_gone_is_not_counted(): void
    {
        [$a, $b] = [$this->ready('a.jpg'), $this->ready('b.jpg')];
        $this->delete_([$a->id])->assertJsonPath('deleted', 1);

        $this->delete_([$a->id, $b->id])->assertOk()->assertJsonPath('deleted', 1)->assertJsonPath('total', 0)->assertJsonPath('cover', null);
    }

    public function test_another_photographer_and_another_album_change_nothing(): void
    {
        $photo = $this->ready('a.jpg');
        $other = $this->publishedAlbum('Krikštynos');
        $body = ['photos' => [$photo->id], 'confirm' => 1];

        $this->asDevice($this->signIn())->postJson(route('app.albums.photos.delete', ['album' => $this->album->id]), $body)->assertNotFound();
        $this->asNewBrowser()->postJson(route('app.albums.photos.delete', ['album' => $this->album->id]), $body)->assertUnauthorized();
        $this->asDevice($this->ownerDevice)->postJson(route('app.albums.photos.delete', ['album' => $other->id]), $body)
            ->assertOk()->assertJsonPath('deleted', 0);
        $this->assertSame([false], $this->deleted($photo));
    }

    public function test_bad_requests_answer_as_json_and_delete_nothing(): void
    {
        $photo = $this->ready('a.jpg');
        $url = route('app.albums.photos.delete', ['album' => $this->album->id]);

        $this->asDevice($this->ownerDevice)->postJson($url, ['photos' => [$photo->id]])->assertUnprocessable();
        $this->postJson($url, ['photos' => [], 'confirm' => 1])->assertUnprocessable();
        $this->assertSame([false], $this->deleted($photo));
    }

    public function test_restoring_without_space_says_so_and_restores_nothing(): void
    {
        $photo = $this->ready('a.jpg');
        $this->delete_([$photo->id])->assertOk();
        $this->account->refresh()->forceFill(['quota_bytes' => 1])->save();

        $this->restore([$photo->id])->assertStatus(409)->assertExactJson(['message' => __('ftdsk.albums.trash.no_space')]);
        $this->assertSame([true], $this->deleted($photo));
    }

    /** Cmd/Ctrl+A ir Delete didelėje galerijoje: viena užklausa. Skriptas siunčia JSON, nes formos laukų skaičių riboja max_input_vars (testas to nepatikrina). */
    public function test_a_thousand_photos_are_deleted_in_one_request(): void
    {
        $sample = $this->ready('0000.jpg')->getAttributes();
        $ids = [$sample['id']];
        $rows = [];

        foreach (range(1, 999) as $i) {
            $id = strtolower((string) str()->ulid());
            $ids[] = $id;
            $rows[] = ['id' => $id, 'original_name' => sprintf('%04d.jpg', $i), 'original_key' => 'x/'.$id, 'uploaded_seq' => $i + 1] + $sample;
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('photos')->insert($chunk);
        }
        $this->account->forceFill(['bytes_originals' => 1000 * 1000])->save();

        $this->delete_($ids)->assertOk()->assertJsonPath('deleted', 1000)->assertJsonPath('total', 0);
        $this->assertSame(1000, DB::table('photos')->whereNotNull('deleted_at')->count());
    }

    public function test_moving_and_sorting_answer_the_mode_and_give_the_order_the_screen_shows(): void
    {
        [$a, $b, $c, $d] = [$this->ready('a.jpg'), $this->ready('b.jpg'), $this->ready('Ceremonija/c.jpg'), $this->ready('Ceremonija/d.jpg')];
        $move = fn (array $ids, string $to): TestResponse => $this->asDevice($this->ownerDevice)
            ->postJson(route('app.albums.order.photos', ['album' => $this->album->id]), ['photos' => $ids, 'to' => $to]);

        // Kiekviena lieka savo skyriuje – taip pat perkelia ir album-select.js.
        $move([$b->id, $d->id], 'start')->assertOk()->assertExactJson(['mode' => 'manual']);
        $this->assertSame([$b->id, $a->id, $d->id, $c->id], $this->shown());
        $move([$b->id], 'end')->assertOk();
        $this->assertSame([$a->id, $b->id, $d->id, $c->id], $this->shown());

        $this->postJson(route('app.albums.order.update', ['album' => $this->album->id]), ['mode' => 'name'])->assertOk()->assertExactJson(['mode' => 'name']);
        $this->assertSame([$a->id, $b->id, $c->id, $d->id], $this->shown());
        $this->postJson(route('app.albums.order.update', ['album' => $this->album->id]), ['mode' => 'kita'])->assertUnprocessable();
        $move([], 'start')->assertUnprocessable();
    }

    public function test_the_cover_answers_with_the_photo_that_is_now_shown(): void
    {
        [$a, $b] = [$this->ready('a.jpg'), $this->ready('Ceremonija/b.jpg')];
        $url = route('app.albums.cover.update', ['album' => $this->album->id]);

        $this->asDevice($this->ownerDevice)->postJson($url, ['photo' => $b->id])->assertOk()
            ->assertJsonPath('cover.id', $b->id)->assertJsonPath('cover.name', 'b.jpg');
        $this->assertSame($b->id, $this->album->refresh()->cover_photo_id);
        $this->postJson($url, ['photo' => null])->assertOk()->assertJsonPath('cover.id', $a->id);
    }

    /** Be JS formos grįžta į savo puslapius ir įrašo tą patį. */
    public function test_the_plain_forms_still_redirect_to_their_pages(): void
    {
        $photo = $this->ready('a.jpg');
        $album = ['album' => $this->album->id];
        $this->asDevice($this->ownerDevice);

        $this->post(route('app.albums.order.photos', $album), ['photos' => [$photo->id], 'to' => 'end'])->assertRedirect(route('app.albums.order', $album));
        $this->assertSame('manual', $this->album->refresh()->sort_mode);
        $this->post(route('app.albums.order.update', $album), ['mode' => 'name'])->assertRedirect(route('app.albums.order', $album));
        $this->post(route('app.albums.cover.update', $album), ['photo' => $photo->id])->assertRedirect(route('app.albums.cover', $album));
        $this->assertSame($photo->id, $this->album->refresh()->cover_photo_id);
    }

    public function test_another_photographer_cannot_reorder_or_set_the_cover(): void
    {
        $photo = $this->ready('a.jpg');
        $album = ['album' => $this->album->id];
        $this->asDevice($this->signIn());

        $this->postJson(route('app.albums.order.photos', $album), ['photos' => [$photo->id], 'to' => 'start'])->assertNotFound();
        $this->postJson(route('app.albums.order.update', $album), ['mode' => 'name'])->assertNotFound();
        $this->postJson(route('app.albums.cover.update', $album), ['photo' => $photo->id])->assertNotFound();
        $this->assertNull($this->album->refresh()->cover_photo_id);
    }

    /** @return list<string> plytelės ta tvarka, kokia jas rodo ekranas */
    private function shown(): array
    {
        $html = (string) $this->asDevice($this->ownerDevice)->get(route('app.albums.photos', ['album' => $this->album->id]))->assertOk()->getContent();
        preg_match_all('/name="photos\[\]" value="([^"]+)"/', $html, $matches);

        return $matches[1];
    }

    /** @param  list<string>  $ids */
    private function delete_(array $ids): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->postJson(route('app.albums.photos.delete', ['album' => $this->album->id]), ['photos' => $ids, 'confirm' => 1]);
    }

    /** @param  list<string>  $ids */
    private function restore(array $ids): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->postJson(route('app.albums.trash.restore', ['album' => $this->album->id]), ['photos' => $ids]);
    }

    /** @param  list<Photo>  $marked */
    private function guest(array $marked): Guest
    {
        $guest = $this->album->guests()->create(['email' => 'ona@example.test']);
        foreach ($marked as $photo) {
            DB::table('guest_marks')->insert(['guest_id' => $guest->id, 'photo_id' => $photo->id]);
        }

        return $guest;
    }

    /** @return list<bool> */
    private function deleted(Photo ...$photos): array
    {
        return array_values(array_map(fn (Photo $photo) => $photo->refresh()->deleted_at !== null, $photos));
    }
}
