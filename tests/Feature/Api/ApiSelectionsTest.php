<?php

namespace Tests\Feature\Api;

use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Guest;
use App\Models\Photo;
use App\Services\ApiTokens;
use App\Services\GuestMarks;
use App\Services\PhotoTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * API įskiepiui: svečių atranka (D-427, D-444; docs/api.md).
 */
class ApiSelectionsTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $first;

    private Photo $second;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-20 18:00:00');
        $this->setUpGallery();
        $this->first = $this->uploaded('Vakaras/IMG_1.jpg');
        $this->second = $this->uploaded('IMG_2.jpg');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_submitted_and_current_lists_come_with_photo_ids_and_names(): void
    {
        $ona = $this->guest('ona@example.test', [$this->second, $this->first]);
        $ona->forceFill(['pick_limit' => 5])->save();
        app(GuestMarks::class)->submit($ona);
        $this->travel(1)->minutes();
        $petras = $this->guest('petras@example.test', [$this->second]);
        $empty = $this->guest('tuscias@example.test', []);

        $response = $this->selections($this->account)->assertOk();

        $first = ['id' => $this->first->id, 'name' => 'Vakaras/IMG_1.jpg'];
        $second = ['id' => $this->second->id, 'name' => 'IMG_2.jpg'];
        $this->assertSame(['selections' => [
            ['guest_id' => $ona->id, 'email' => 'ona@example.test', 'submitted_at' => '2026-12-20T18:00:00+00:00', 'limit' => 5, 'photos' => [$first, $second]],
            ['guest_id' => $petras->id, 'email' => 'petras@example.test', 'submitted_at' => null, 'limit' => null, 'photos' => [$second]],
            ['guest_id' => $empty->id, 'email' => 'tuscias@example.test', 'submitted_at' => null, 'limit' => null, 'photos' => []],
        ]], $response->json());
    }

    public function test_deleted_and_failed_photos_and_other_galleries_are_not_listed(): void
    {
        $guest = $this->guest('ona@example.test', [$this->first, $this->second]);
        app(PhotoTransitions::class)->delete($this->album, [$this->first->id]);
        $this->second->forceFill(['status' => PhotoStatus::Failed])->save();
        $other = $this->publishedAlbum('Krikštynos');
        $other->guests()->create(['email' => 'kitas@example.test']);

        $this->selections($this->account)->assertOk()
            ->assertJsonCount(1, 'selections')
            ->assertJsonPath('selections.0.guest_id', $guest->id)
            ->assertJsonPath('selections.0.photos', []);
    }

    public function test_a_replaced_photo_comes_with_its_new_id_while_it_is_still_processing(): void
    {
        $this->guest('ona@example.test', [$this->second]);

        $new = $this->accepted('IMG_2.jpg', 'kitas turinys');

        $this->assertNotSame($this->second->id, $new->id);
        $this->assertSame(PhotoStatus::Processing, $new->refresh()->status);
        $this->selections($this->account)->assertJsonPath('selections.0.photos', [['id' => $new->id, 'name' => 'IMG_2.jpg']]);
    }

    public function test_a_reopened_list_is_current_again(): void
    {
        $guest = $this->guest('ona@example.test', [$this->first]);
        $guest->forceFill(['pick_limit' => 5])->save();
        app(GuestMarks::class)->submit($guest);
        app(GuestMarks::class)->reopen($guest);

        $this->selections($this->account)->assertJsonPath('selections.0.submitted_at', null)->assertJsonCount(1, 'selections.0.photos');
    }

    public function test_it_works_without_ftdsk_plus_but_only_for_the_owner_with_a_token(): void
    {
        $this->guest('ona@example.test', [$this->first]);
        $this->account->forceFill(['plan' => 'free', 'plan_until' => null])->save();
        $this->selections($this->account)->assertOk()->assertJsonCount(1, 'selections');

        $this->selections($this->accountOf($this->signIn()))->assertNotFound()->assertJsonPath('error', 'not_found');
        $this->asNewBrowser()->withToken('ftdsk_wrong')->getJson($this->address())->assertUnauthorized();

        $this->album->forceFill(['trashed_at' => now()])->save();
        $this->selections($this->account)->assertNotFound();
    }

    public function test_the_number_of_queries_does_not_grow_with_guests(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->selections($this->account)->assertOk();

            return count(DB::getQueryLog());
        };
        $this->guest('a@example.test', [$this->first]);
        $one = $count();

        foreach (range(1, 5) as $i) {
            $this->guest('b'.$i.'@example.test', [$this->first, $this->second]);
        }

        // Tokeno išdavimas ir panaudojimo laikas – tie patys abiem atvejais.
        $this->assertSame($one, $count());
    }

    /**
     * @param  list<Photo>  $photos
     */
    private function guest(string $email, array $photos): Guest
    {
        $guest = $this->album->guests()->create(['email' => $email]);

        foreach ($photos as $photo) {
            app(GuestMarks::class)->mark($guest, $photo->id);
        }

        return $guest;
    }

    private function address(): string
    {
        return '/api/v1/albums/'.$this->album->id.'/selections';
    }

    /**
     * @return TestResponse<Response>
     */
    private function selections(Account $account): TestResponse
    {
        $secret = app(ApiTokens::class)->issue($account, 'Lightroom')['secret'];

        return $this->asNewBrowser()->withToken($secret)->getJson($this->address());
    }
}
