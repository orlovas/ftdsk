<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\GuestAccess;
use App\Models\Album;
use App\Services\GalleryAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * B-02, PR 4 (4c-2): fotografo ekranas galerijos prieigai – režimas, slaptažodis, laikinas slaptažodis ir jo terminas
 * (D-131, D-132, D-139). Svečio pusė – GalleryAccessTest.
 */
class AlbumAccessTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
        $id = $this->asDevice($this->device)
            ->postJson(route('app.albums.store'), ['title' => 'Vestuvės'])
            ->assertCreated()
            ->json('id');
        $this->album = Album::query()->findOrFail($id);
    }

    // ------------------------------------------------------------ ekranas

    public function test_the_screen_offers_the_four_modes_with_the_current_one_checked(): void
    {
        $response = $this->asDevice($this->device)->get($this->screen())->assertOk();

        foreach (AccessMode::cases() as $mode) {
            $response->assertSee('name="mode" value="'.$mode->value.'"', false)->assertSee($mode->label());
        }

        $this->assertSame(['open'], $this->checkedModes($response));

        // Paslėpti kitų režimų laukeliai neturi stabdyti formos naršyklėje: tikrina tik serveris.
        $response->assertSee('novalidate', false)->assertDontSee('minlength', false)->assertDontSee('required', false);

        $this->save(['mode' => 'closed']);

        $this->assertSame(['closed'], $this->checkedModes($this->asDevice($this->device)->get($this->screen())));
    }

    public function test_only_the_owner_reaches_the_screen(): void
    {
        $stranger = $this->signIn();

        $this->asDevice($stranger)->get($this->screen())->assertNotFound();
        $this->asDevice($stranger)->post($this->action(), ['mode' => 'closed'])->assertNotFound();
        $this->asNewBrowser()->get($this->screen())->assertUnauthorized();
        $this->asNewBrowser()->post($this->action(), ['mode' => 'closed'])->assertUnauthorized();

        $this->assertSame(AccessMode::Open, $this->album->fresh()?->access_mode);
    }

    public function test_the_album_list_and_the_album_screen_link_to_it(): void
    {
        $this->asDevice($this->device)->get(route('app.albums'))
            ->assertSee($this->screen())
            ->assertSee(AccessMode::Open->label());

        $this->asDevice($this->device)->get(route('app.albums.show', ['album' => $this->album->id]))
            ->assertSee($this->screen())
            ->assertSee(__('ftdsk.access.link', ['mode' => AccessMode::Open->label()]));
    }

    // ------------------------------------------------------------ slaptažodis

    public function test_a_password_is_stored_only_as_a_hash_and_locks_guests_out(): void
    {
        $this->save(['mode' => 'password', 'password' => 'bandymas'])
            ->assertRedirect($this->screen())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('access_saved');

        $album = $this->fresh();

        $this->assertSame(AccessMode::Password, $album->access_mode);
        $this->assertTrue(Hash::check('bandymas', (string) $album->password_hash));
        $this->assertSame(GuestAccess::Locked, $this->guestAccess($album));

        $this->asDevice($this->device)->get($this->screen())
            ->assertSee(__('ftdsk.access.kept'))
            ->assertDontSee('bandymas')
            ->assertDontSee((string) $album->password_hash);
    }

    public function test_the_first_password_cannot_be_empty(): void
    {
        $this->save(['mode' => 'password', 'password' => '   '])
            ->assertSessionHasErrors(['password' => __('ftdsk.access.password_required')]);

        $this->assertSame(AccessMode::Open, $this->fresh()->access_mode);
        $this->assertNull($this->fresh()->password_hash);
    }

    public function test_a_password_must_be_six_to_thirty_two_characters_and_fit_the_hash(): void
    {
        $message = __('ftdsk.access.password_length', ['min' => 6, 'max' => 32]);

        foreach (['penki', str_repeat('a', 33), ['bandymas']] as $password) {
            $this->save(['mode' => 'password', 'password' => $password])->assertSessionHasErrors(['password' => $message]);
        }

        // 19 keturių baitų ženklų telpa į 32 ženklus, bet ne į 72 baitus, kuriuos naudoja bcrypt.
        $this->save(['mode' => 'password', 'password' => str_repeat('📷', 19)])
            ->assertSessionHasErrors(['password' => __('ftdsk.access.password_bytes')]);

        $this->assertNull($this->fresh()->password_hash);

        foreach (['šešiųž', str_repeat('ą', 32)] as $password) {
            $this->save(['mode' => 'password', 'password' => $password])->assertSessionHasNoErrors();
            $this->assertTrue(Hash::check($password, (string) $this->fresh()->password_hash));
        }
    }

    public function test_an_empty_field_keeps_the_password_and_a_new_one_replaces_it(): void
    {
        $this->save(['mode' => 'password', 'password' => 'bandymas']);
        $first = $this->fresh()->password_hash;

        $this->save(['mode' => 'open']);
        $this->save(['mode' => 'password', 'password' => ''])->assertSessionHasNoErrors();

        $this->assertSame(AccessMode::Password, $this->fresh()->access_mode);
        $this->assertSame($first, $this->fresh()->password_hash);

        $this->save(['mode' => 'password', 'password' => 'kitas-slaptas'])->assertSessionHasNoErrors();

        $this->assertFalse(Hash::check('bandymas', (string) $this->fresh()->password_hash));
        $this->assertTrue(Hash::check('kitas-slaptas', (string) $this->fresh()->password_hash));
    }

    public function test_spaces_around_a_password_are_dropped(): void
    {
        $this->save(['mode' => 'password', 'password' => '  bandymas  ']);
        $this->save(['mode' => 'temporary', 'temporary_password' => " rodyti\t", 'temporary_days' => '7']);

        $this->assertTrue(Hash::check('bandymas', (string) $this->fresh()->password_hash));
        $this->assertTrue(Hash::check('rodyti', (string) $this->fresh()->temp_password_hash));
    }

    // ------------------------------------------------------------ laikinas slaptažodis

    public function test_a_temporary_password_gives_view_only_access_for_the_chosen_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));

        $this->save(['mode' => 'temporary', 'temporary_password' => 'rodyti', 'temporary_days' => '7'])->assertSessionHasNoErrors();

        $album = $this->fresh();

        $this->assertSame(AccessMode::Temporary, $album->access_mode);
        $this->assertNull($album->password_hash);
        $this->assertTrue(Hash::check('rodyti', (string) $album->temp_password_hash));
        $this->assertSame('2026-12-08 10:00:00', $album->temp_password_expires_at?->format('Y-m-d H:i:s'));

        $session = $this->guestSession();
        $this->assertTrue(app(GalleryAccess::class)->unlock($album, $session, 'rodyti'));
        $this->assertSame(GuestAccess::View, app(GalleryAccess::class)->of($album, $session));

        $this->save(['mode' => 'temporary', 'temporary_days' => '30']);

        $this->assertSame('2026-12-31 10:00:00', $this->fresh()->temp_password_expires_at?->format('Y-m-d H:i:s'));
    }

    public function test_the_form_suggests_the_term_from_the_config(): void
    {
        $this->assertMatchesRegularExpression('/name="temporary_days"[^>]*value="7"/', $this->screenHtml());

        config(['ftdsk.gallery_access.temporary_default_days' => 5]);

        $this->assertMatchesRegularExpression('/name="temporary_days"[^>]*value="5"/', $this->screenHtml());
    }

    public function test_the_form_suggests_the_remaining_days_so_saving_it_again_does_not_shorten_the_term(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $this->save(['mode' => 'temporary', 'temporary_password' => 'rodyti', 'temporary_days' => '30']);

        $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));
        $this->assertMatchesRegularExpression('/name="temporary_days"[^>]*value="29"/', $this->screenHtml());

        // Liko 28,5 dienos: siūloma 29, ir išsaugota forma terminą tik prailgina pusdieniu, ne sutrumpina.
        $this->travelTo(Carbon::parse('2026-12-02 22:00:00'));
        $this->assertMatchesRegularExpression('/name="temporary_days"[^>]*value="29"/', $this->screenHtml());
        $this->save(['mode' => 'temporary', 'temporary_days' => '29'])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-31 22:00:00', $this->fresh()->temp_password_expires_at?->format('Y-m-d H:i:s'));
    }

    public function test_a_rejected_array_in_the_old_input_does_not_break_the_screen(): void
    {
        $this->asDevice($this->device)
            ->withSession(['_old_input' => ['mode' => 'temporary', 'temporary_days' => ['7']]])
            ->get($this->screen())
            ->assertOk()
            ->assertSee('name="temporary_days"', false);
    }

    public function test_the_term_must_be_whole_days_within_the_limit(): void
    {
        $message = __('ftdsk.access.days_invalid', ['max' => 90]);

        foreach (['0', '91', '2.5', 'savaitė', '', ['7']] as $days) {
            $this->save(['mode' => 'temporary', 'temporary_password' => 'rodyti', 'temporary_days' => $days])
                ->assertSessionHasErrors(['temporary_days' => $message]);
        }

        $this->assertSame(AccessMode::Open, $this->fresh()->access_mode);
        $this->assertNull($this->fresh()->temp_password_hash);

        $this->save(['mode' => 'temporary', 'temporary_password' => 'rodyti', 'temporary_days' => '90'])->assertSessionHasNoErrors();
    }

    public function test_the_temporary_mode_needs_its_own_password(): void
    {
        $this->save(['mode' => 'password', 'password' => 'bandymas']);

        $this->save(['mode' => 'temporary', 'temporary_days' => '7'])
            ->assertSessionHasErrors(['temporary_password' => __('ftdsk.access.password_required')]);

        $this->assertSame(AccessMode::Password, $this->fresh()->access_mode);
        $this->assertNull($this->fresh()->temp_password_hash);
    }

    public function test_saving_again_keeps_the_temporary_password_and_restarts_the_term(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $this->save(['mode' => 'temporary', 'temporary_password' => 'rodyti', 'temporary_days' => '7']);
        $hash = $this->fresh()->temp_password_hash;

        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->assertSame(GuestAccess::Closed, $this->guestAccess($this->fresh()));
        $this->assertStringContainsString(e(__('ftdsk.access.state.expired')), $this->screenHtml());

        $this->save(['mode' => 'temporary', 'temporary_password' => '', 'temporary_days' => '7'])->assertSessionHasNoErrors();

        $this->assertSame($hash, $this->fresh()->temp_password_hash);
        $this->assertSame('2026-12-17 10:00:00', $this->fresh()->temp_password_expires_at?->format('Y-m-d H:i:s'));
    }

    public function test_the_screen_shows_the_end_of_the_term_in_lithuanian_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $this->save(['mode' => 'temporary', 'temporary_password' => 'rodyti', 'temporary_days' => '7']);

        $this->assertStringContainsString(
            e(__('ftdsk.access.state.valid_until', ['date' => '2026-12-08 12:00'])),
            $this->screenHtml(),
        );
    }

    public function test_a_failed_form_does_not_put_the_temporary_password_back_into_the_session(): void
    {
        $this->save(['mode' => 'temporary', 'temporary_password' => 'rodyti', 'temporary_days' => '0'])
            ->assertSessionHasErrors('temporary_days')
            ->assertSessionHasInput('temporary_days', '0');

        $this->assertArrayNotHasKey('temporary_password', (array) session('_old_input'));
    }

    // ------------------------------------------------------------ kiti režimai

    public function test_fields_of_other_modes_are_ignored(): void
    {
        foreach (['open', 'closed'] as $mode) {
            $this->save(['mode' => $mode, 'password' => 'x', 'temporary_password' => 'y', 'temporary_days' => '0'])
                ->assertSessionHasNoErrors();

            $album = $this->fresh();

            $this->assertSame($mode, $album->access_mode?->value);
            $this->assertNull($album->password_hash);
            $this->assertNull($album->temp_password_hash);
            $this->assertNull($album->temp_password_expires_at);
        }

        $this->assertSame(GuestAccess::Closed, $this->guestAccess($this->fresh()));
    }

    public function test_an_unknown_mode_is_refused(): void
    {
        foreach (['', 'public', ['open']] as $mode) {
            $this->save(['mode' => $mode])->assertSessionHasErrors(['mode' => __('ftdsk.access.mode_invalid')]);
        }

        $this->save([])->assertSessionHasErrors('mode');

        $this->assertSame(AccessMode::Open, $this->fresh()->access_mode);
    }

    // ------------------------------------------------------------ pagalbininkai

    private function screen(): string
    {
        return route('app.albums.access', ['album' => $this->album->id]);
    }

    private function action(): string
    {
        return route('app.albums.access.update', ['album' => $this->album->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function save(array $data): TestResponse
    {
        return $this->asDevice($this->device)->post($this->action(), $data);
    }

    private function screenHtml(): string
    {
        return (string) $this->asDevice($this->device)->get($this->screen())->assertOk()->getContent();
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    private function checkedModes(TestResponse $response): array
    {
        preg_match_all('/<input type="radio" name="mode" value="([a-z]+)"[^>]*\bchecked\b/', (string) $response->getContent(), $found);

        return $found[1];
    }

    private function fresh(): Album
    {
        return $this->album->fresh() ?? $this->fail('Albumas dingo.');
    }

    private function guestSession(): Store
    {
        return new Store('svecias', new ArraySessionHandler(120));
    }

    private function guestAccess(Album $album): GuestAccess
    {
        return app(GalleryAccess::class)->of($album, $this->guestSession());
    }
}
