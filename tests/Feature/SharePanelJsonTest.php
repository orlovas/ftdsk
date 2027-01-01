<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\GuestEmailAsk;
use App\Models\Album;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Lango „Bendrinti“ užklausos: prieiga, PIN ir el. pašto klausimas su JSON atsakymu. Paprastos formos be JS tikrina
 * AlbumAccessTest, AlbumPinTest ir AlbumGuestsTest.
 */
class SharePanelJsonTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
        $id = $this->asDevice($this->device)->postJson(route('app.albums.store'), ['title' => 'Vestuvės'])->assertCreated()->json('id');
        $this->album = Album::query()->findOrFail($id);
    }

    public function test_a_password_mode_is_saved_and_the_password_never_comes_back(): void
    {
        $response = $this->send($this->device, 'app.albums.access.update', ['mode' => 'password', 'password' => 'slapta-gele-77'])
            ->assertOk()
            ->assertJson(['mode' => 'password', 'access' => AccessMode::Password->label(), 'has_password' => true, 'has_temporary' => false]);

        $this->assertStringNotContainsString('slapta-gele-77', (string) $response->getContent());
        $this->assertSame(AccessMode::Password, $this->fresh()->access_mode);
    }

    public function test_a_missing_password_is_a_field_error_and_nothing_changes(): void
    {
        $this->send($this->device, 'app.albums.access.update', ['mode' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->assertSame(AccessMode::Open, $this->fresh()->access_mode);
    }

    public function test_the_pin_is_saved_and_never_comes_back(): void
    {
        $response = $this->send($this->device, 'app.albums.access.pin', ['action' => 'save', 'pin' => '4071'])
            ->assertOk()
            ->assertJson(['pin_on' => true]);

        $this->assertStringNotContainsString('4071', (string) $response->getContent());
        $this->assertSame('4071', $this->fresh()->download_pin_encrypted);

        $this->send($this->device, 'app.albums.access.pin', ['action' => 'off'])->assertOk()->assertJson(['pin_on' => false]);
        $this->assertNull($this->fresh()->download_pin_encrypted);
    }

    public function test_the_email_question_is_saved(): void
    {
        $this->send($this->device, 'app.albums.guests.ask', ['ask' => 'entry'])
            ->assertOk()
            ->assertJson(['ask' => 'entry', 'ask_label' => __('guests.ask.entry')]);

        $this->assertSame(GuestEmailAsk::Entry, $this->fresh()->guest_email_ask);
    }

    public function test_a_temporary_password_never_comes_back(): void
    {
        $response = $this->send($this->device, 'app.albums.access.update', ['mode' => 'temporary', 'temporary_password' => 'trumpa-vasara-31', 'temporary_days' => 3])
            ->assertOk()
            ->assertJson(['has_temporary' => true, 'days' => 3]);

        $this->assertStringNotContainsString('trumpa-vasara-31', (string) $response->getContent());
    }

    public function test_the_window_leaves_the_other_pin_choices_as_they_are(): void
    {
        $this->album->forceFill(['pin_web_free' => true, 'pin_singles_free' => true])->save();

        $this->send($this->device, 'app.albums.access.pin', ['action' => 'save', 'pin' => '4071'])->assertOk();

        $this->assertTrue($this->fresh()->pin_web_free);
        $this->assertTrue($this->fresh()->pin_singles_free);
    }

    public function test_a_wrong_pin_or_question_is_a_field_error(): void
    {
        $this->send($this->device, 'app.albums.access.pin', ['action' => 'save', 'pin' => '12'])->assertStatus(422)->assertJsonValidationErrors(['pin']);
        $this->send($this->device, 'app.albums.guests.ask', ['ask' => 'niekada'])->assertStatus(422)->assertJsonValidationErrors(['ask']);
    }

    public function test_another_photographers_album_is_not_found_and_stays_as_it_was(): void
    {
        $other = $this->signIn();

        $this->send($other, 'app.albums.access.update', ['mode' => 'closed'])->assertNotFound();
        $this->send($other, 'app.albums.access.pin', ['action' => 'random'])->assertNotFound();
        $this->send($other, 'app.albums.guests.ask', ['ask' => 'entry'])->assertNotFound();

        $album = $this->fresh();
        $this->assertSame(AccessMode::Open, $album->access_mode);
        $this->assertNull($album->download_pin_encrypted);
        $this->assertSame($this->album->guest_email_ask, $album->guest_email_ask);
    }

    /** Užblokuotoje galerijoje formos veikia ir toliau (svečiui ji uždaryta dėl blokavimo) – JSON nieko nekeičia. */
    public function test_a_blocked_gallery_answers_as_the_form_does_and_says_it_is_blocked(): void
    {
        $this->album->forceFill(['blocked_at' => now()])->save();

        $status = $this->send($this->device, 'app.albums.access.update', ['mode' => 'closed'])->assertOk()->json('status');

        $this->assertStringContainsString(__('ftdsk.blocked.label'), (string) $status);
        $this->assertSame(AccessMode::Closed, $this->fresh()->access_mode);
    }

    /**
     * @param  array<string, string>  $data
     * @return TestResponse<Response>
     */
    private function send(string $device, string $route, array $data): TestResponse
    {
        return $this->asDevice($device)->postJson(route($route, ['album' => $this->album->id]), $data);
    }

    private function fresh(): Album
    {
        return $this->album->fresh() ?? $this->fail('Albumas dingo.');
    }
}
