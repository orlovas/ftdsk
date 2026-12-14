<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Jobs\SendGuestListSubmitted;
use App\Mail\GuestListSubmitted;
use App\Models\Guest;
use App\Models\Photo;
use App\Services\GuestMarks;
use App\Services\PhotoTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * „Išsirinkite N“ (F1–F3, F6; docs/favorites.md): riba, „Pateikti“, uždarytas sąrašas, leidimas keisti ir laiškas
 * fotografui.
 */
class GuestListTest extends TestCase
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
        $this->postJson($this->route('favorites.guest'), ['email' => 'ona@example.test'])->assertOk();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_marks_stop_at_the_limit_of_the_list(): void
    {
        $this->limit(1);

        $this->mark($this->first)->assertOk()->assertJsonPath('limit', 1);
        $this->mark($this->second)->assertStatus(409)->assertJsonPath('error', 'limit_reached');
        // Jau pažymėtos pakartojimas ribos neviršija.
        $this->mark($this->first)->assertOk()->assertJsonPath('count', 1);

        $this->deleteJson($this->route('favorites.unmark', $this->first))->assertOk();
        $this->mark($this->second)->assertOk();
    }

    public function test_marking_alone_writes_to_nobody(): void
    {
        $this->limit(2);
        $this->mark($this->first)->assertOk();

        Queue::assertNotPushed(SendGuestListSubmitted::class);
    }

    public function test_a_submitted_list_is_closed_and_the_photographer_is_told_once(): void
    {
        $this->limit(2);
        $this->mark($this->first);

        $this->submit()->assertOk()->assertJsonPath('list.submitted', true)->assertJsonPath('list.count', 1);

        $this->mark($this->second)->assertStatus(409)->assertJsonPath('error', 'list_submitted');
        $this->deleteJson($this->route('favorites.unmark', $this->first))->assertStatus(409);
        $this->submit()->assertStatus(409)->assertJsonPath('error', 'list_submitted');

        $this->assertSame([$this->first->id], app(GuestMarks::class)->ids($this->guest()));
        Queue::assertPushed(SendGuestListSubmitted::class, 1);
    }

    public function test_only_a_list_with_a_number_is_submitted(): void
    {
        $this->mark($this->first);

        $this->submit()->assertStatus(409)->assertJsonPath('error', 'no_list');

        $this->assertNull($this->guest()->submitted_at);
        Queue::assertNotPushed(SendGuestListSubmitted::class);
    }

    public function test_an_empty_list_or_one_over_the_limit_is_not_submitted(): void
    {
        $this->limit(1);
        $this->submit()->assertStatus(422)->assertJsonPath('error', 'nothing_marked');

        // Ištrinta atlaisvina vietą, o atkurta grįžta: sąraše dvi, riba – viena.
        $this->mark($this->first);
        app(PhotoTransitions::class)->delete($this->album, [$this->first->id]);
        $this->mark($this->second)->assertOk();
        app(PhotoTransitions::class)->restore($this->album, [$this->first->id]);

        $this->submit()->assertStatus(409)->assertJsonPath('error', 'limit_reached');
        Queue::assertNotPushed(SendGuestListSubmitted::class);
    }

    public function test_a_closed_gallery_takes_no_submit(): void
    {
        $this->limit(1);
        $this->mark($this->first);
        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();

        $this->submit()->assertForbidden()->assertJsonPath('error', 'favorites_unavailable');

        $this->assertNull($this->guest()->submitted_at);
    }

    public function test_the_photographer_can_open_the_list_again(): void
    {
        $this->limit(2);
        $this->mark($this->first);
        $this->submit();

        app(GuestMarks::class)->reopen($this->guest());

        $this->assertNotNull($this->guest()->reopened_at);
        $this->mark($this->second)->assertOk()->assertJsonPath('count', 2);
        $this->submit()->assertOk();
        Queue::assertPushed(SendGuestListSubmitted::class, 2);
    }

    public function test_the_letter_names_the_gallery_the_guest_and_the_numbers(): void
    {
        Mail::fake();
        $this->limit(30);
        $this->mark($this->first);
        $this->submit();
        $job = new SendGuestListSubmitted($this->guest()->id);

        $job->handle(app(GuestMarks::class));

        Mail::assertSent(GuestListSubmitted::class, function (GuestListSubmitted $mail): bool {
            $mail->assertTo('jonas@example.com')
                ->assertSeeInText('Vestuvės')
                ->assertSeeInText('ona@example.test')
                ->assertSeeInText('1 iš 30')
                ->assertSeeInText(route('app.albums.guests', ['album' => $this->album->id]));

            return true;
        });
    }

    /** Tekstinis laiškas: pavadinimo ženklai nekeičiami į HTML esybes. */
    public function test_the_letter_keeps_the_title_as_written(): void
    {
        $mail = new GuestListSubmitted('Tomas & Ona\'s', 'ona@example.test', 1, 2, 'https://ftd.sk/x');

        $mail->assertSeeInText('Tomas & Ona\'s', false)->assertDontSeeInText('&amp;', false);
    }

    public function test_no_letter_when_the_list_is_open_again(): void
    {
        Mail::fake();
        $this->limit(2);
        $this->mark($this->first);
        $this->submit();
        app(GuestMarks::class)->reopen($this->guest());

        (new SendGuestListSubmitted($this->guest()->id))->handle(app(GuestMarks::class));

        Mail::assertNothingSent();
    }

    private function limit(int $limit): void
    {
        $this->guest()->forceFill(['pick_limit' => $limit])->save();
    }

    private function guest(): Guest
    {
        return Guest::query()->sole();
    }

    private function route(string $name, ?Photo $photo = null): string
    {
        return route('gallery.'.$name, ['photographer' => 'jonas', 'gallery' => $this->album->slug]
            + ($photo === null ? [] : ['photo' => $photo->id]));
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
    private function submit(): TestResponse
    {
        return $this->postJson($this->route('favorites.submit'));
    }
}
