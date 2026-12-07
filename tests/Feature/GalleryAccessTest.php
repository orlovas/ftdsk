<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Photo;
use App\Services\GalleryAccess;
use App\Storage\PreviewStore;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 4 (4c-1): galerijos režimai svečio pusėje – slaptažodis, uždaryta, laikinas slaptažodis (D-131, D-132,
 * D-139). Priėmimo 5 punktas: be slaptažodžio neatiduodamas nė vienas peržiūros adresas (D-140).
 */
class GalleryAccessTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->ready('a.jpg');
        $this->ready('b.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    // ------------------------------------------------------------ slaptažodis

    public function test_a_password_gallery_gives_no_preview_address_on_any_of_its_pages_without_the_password(): void
    {
        $this->withPassword('slaptas');

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('Vestuvės')
            ->assertSee('name="password"', false));

        $this->assertNoPreviews($this->get($this->photoUrlOf($this->photo))->assertRedirect($this->urlOf($this->album)));
        $this->assertNoPreviews($this->get($this->downloadUrlOf($this->photo))->assertRedirect($this->urlOf($this->album)));
        $this->assertNoPreviews($this->getJson($this->downloadUrlOf($this->photo))->assertForbidden()->assertJsonMissingPath('url'));

        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_the_right_password_opens_the_grid_the_photo_and_the_download(): void
    {
        $this->withPassword('slaptas');

        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect($this->urlOf($this->album));

        $this->get($this->urlOf($this->album))->assertOk()->assertSee($this->previewOf($this->photo, 'thumb'), false);
        $this->get($this->photoUrlOf($this->photo))->assertOk()->assertSee('id="photo-save"', false);
        $this->get($this->downloadUrlOf($this->photo))->assertRedirect();
        $this->getJson($this->downloadUrlOf($this->photo))->assertOk()->assertJsonPath('name', 'a.jpg');

        // Kitas svečias (kita sesija) slaptažodžio neturi.
        $this->flushSession();
        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertSee('name="password"', false));
    }

    public function test_a_wrong_password_opens_nothing_and_says_so(): void
    {
        $this->withPassword('slaptas');

        $this->post($this->urlOf($this->album), ['password' => 'neteisingas'])
            ->assertRedirect($this->urlOf($this->album))
            ->assertSessionHasErrors(['password' => 'Slaptažodis neteisingas.']);
        $this->post($this->urlOf($this->album), [])->assertSessionHasErrors('password');
        $this->post($this->urlOf($this->album), ['password' => ['slaptas']])->assertSessionHasErrors('password');

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertSee('name="password"', false));
    }

    public function test_after_too_many_wrong_attempts_even_the_right_password_waits_but_only_for_that_address(): void
    {
        config(['ftdsk.gallery_access.max_attempts' => 2, 'ftdsk.gallery_access.decay_seconds' => 600]);
        $this->withPassword('slaptas');

        $this->post($this->urlOf($this->album), ['password' => 'a']);
        $this->post($this->urlOf($this->album), ['password' => 'b']);

        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])
            ->assertSessionHasErrors(['password' => 'Per daug bandymų. Bandyk dar kartą po 10 min.']);
        $this->assertNoPreviews($this->get($this->urlOf($this->album)));

        // Kitas IP adresas nėra užrakintas: svetimas spėliotojas neužrakina galerijos tikriems svečiams.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->post($this->urlOf($this->album), ['password' => 'slaptas'])
            ->assertSessionHasNoErrors();

        $this->travel(11)->minutes();
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post($this->urlOf($this->album), ['password' => 'slaptas'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_new_password_shuts_out_guests_who_typed_the_old_one(): void
    {
        $this->withPassword('senas');
        $this->post($this->urlOf($this->album), ['password' => 'senas']);
        $this->get($this->urlOf($this->album))->assertSee($this->previewOf($this->photo, 'thumb'), false);

        $this->withPassword('naujas');

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertSee('name="password"', false));
        $this->get($this->downloadUrlOf($this->photo))->assertRedirect($this->urlOf($this->album));
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_the_password_of_one_gallery_does_not_open_another(): void
    {
        $this->withPassword('slaptas');
        $other = $this->publishedAlbum('Krikštynos');
        $other->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();

        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);

        $this->get($this->urlOf($other))->assertSee('name="password"', false);

        // Įėjus į antrą, pirma lieka atidaryta: kiekviena galerija įsimenama atskirai.
        $this->post($this->urlOf($other), ['password' => 'slaptas'])->assertSessionHasNoErrors();
        $this->get($this->urlOf($other))->assertDontSee('name="password"', false);
        $this->get($this->urlOf($this->album))->assertSee($this->previewOf($this->photo, 'thumb'), false);
    }

    public function test_a_guest_who_came_from_a_photo_link_is_sent_back_to_that_photo(): void
    {
        $this->withPassword('slaptas');

        $this->get($this->photoUrlOf($this->photo))->assertRedirect($this->urlOf($this->album));
        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect($this->photoUrlOf($this->photo));

        // Atsisiuntimo adresas neįsimenamas: po slaptažodžio svečias atsiduria galerijoje, ne prie failo.
        $this->flushSession();
        $this->get($this->downloadUrlOf($this->photo))->assertRedirect($this->urlOf($this->album));
        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect($this->urlOf($this->album));
    }

    public function test_a_password_in_the_address_is_not_accepted(): void
    {
        $this->withPassword('slaptas');

        $this->post($this->urlOf($this->album).'?password=slaptas')->assertSessionHasErrors('password');
        $this->assertNoPreviews($this->get($this->urlOf($this->album)));
    }

    public function test_one_ipv6_connection_cannot_spread_guesses_over_its_whole_network(): void
    {
        config(['ftdsk.gallery_access.max_attempts' => 2]);
        $this->withPassword('slaptas');

        foreach (['2001:db8:1:2::a', '2001:db8:1:2::b', '2001:db8:1:2:ffff::c'] as $address) {
            $this->withServerVariables(['REMOTE_ADDR' => $address])->post($this->urlOf($this->album), ['password' => 'x']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::d'])
            ->post($this->urlOf($this->album), ['password' => 'slaptas'])
            ->assertSessionHasErrors(['password' => 'Per daug bandymų. Bandyk dar kartą po 15 min.']);

        // Kitas /64 tinklas – kitas svečias.
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::a'])
            ->post($this->urlOf($this->album), ['password' => 'slaptas'])
            ->assertSessionHasNoErrors();
    }

    public function test_ipv4_addresses_written_as_ipv6_are_still_separate_guests(): void
    {
        $guests = app(GalleryAccess::class);

        $this->assertSame('1.2.3.4', $guests->network('::ffff:1.2.3.4'));
        $this->assertSame('1.2.3.4', $guests->network('1.2.3.4'));
        $this->assertNotSame($guests->network('::ffff:1.2.3.4'), $guests->network('::ffff:5.6.7.8'));
        $this->assertSame($guests->network('2001:db8:1:2::a'), $guests->network('2001:db8:1:2:ffff::c'));
        $this->assertNotSame($guests->network('2001:db8:1:2::a'), $guests->network('2001:db8:1:3::a'));
    }

    public function test_login_and_guest_networks_use_their_own_ipv6_prefixes(): void
    {
        config(['ftdsk.login.ipv6_prefix' => 48, 'ftdsk.rate_limits.guest_ipv6_prefix' => 64]);
        $guests = app(GalleryAccess::class);
        $v6 = Request::create('/', 'GET', server: ['REMOTE_ADDR' => '2001:db8:1:2:3::a']);
        $v4 = Request::create('/', 'GET', server: ['REMOTE_ADDR' => '203.0.113.7']);

        $this->assertSame('20010db80001::/48', $guests->loginNetwork($v6));
        $this->assertSame('20010db800010002::/64', $guests->guestNetwork($v6));
        $this->assertSame($guests->network('2001:db8:1:2:3::a', 48), $guests->loginNetwork($v6));
        $this->assertSame($guests->network('2001:db8:1:2:3::a', 64), $guests->guestNetwork($v6));
        // IPv4 prefikso neturi: abu grąžina patį adresą.
        $this->assertSame('203.0.113.7', $guests->loginNetwork($v4));
        $this->assertSame('203.0.113.7', $guests->guestNetwork($v4));

        // Prefiksas imamas iš konfigūracijos kiekvieną kartą, ne įsimenamas.
        config(['ftdsk.login.ipv6_prefix' => 56, 'ftdsk.rate_limits.guest_ipv6_prefix' => 48]);
        $this->assertSame('20010db8000100::/56', $guests->loginNetwork($v6));
        $this->assertSame('20010db80001::/48', $guests->guestNetwork($v6));
    }

    public function test_a_password_mode_without_a_password_is_closed_not_open(): void
    {
        foreach ([null, ''] as $hash) {
            $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => $hash])->save();

            $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertForbidden()->assertSee('Galerija uždaryta', false));
            $this->post($this->urlOf($this->album), ['password' => ''])->assertSessionHasErrors('password');
        }
    }

    // ------------------------------------------------------------ uždaryta

    public function test_a_closed_gallery_shows_the_closed_page_everywhere_and_issues_no_url(): void
    {
        $this->album->forceFill(['access_mode' => AccessMode::Closed, 'password_hash' => Hash::make('slaptas')])->save();

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertForbidden()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('Galerija uždaryta', false)
            ->assertDontSee('name="password"', false));
        $this->assertNoPreviews($this->get($this->photoUrlOf($this->photo))->assertForbidden());
        $this->assertNoPreviews($this->get($this->downloadUrlOf($this->photo))->assertForbidden());
        $this->assertNoPreviews($this->getJson($this->downloadUrlOf($this->photo))->assertForbidden()->assertJsonMissingPath('url'));

        // Nuolatinis slaptažodis uždarytos galerijos neatidaro.
        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertSessionHasErrors('password');
        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertForbidden());

        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_closing_an_open_gallery_closes_it_for_a_guest_already_looking_at_it(): void
    {
        $this->get($this->urlOf($this->album))->assertOk()->assertSee($this->previewOf($this->photo, 'thumb'), false);

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertForbidden());
    }

    // ------------------------------------------------------------ laikinas slaptažodis

    public function test_the_temporary_password_shows_the_photos_but_hides_and_refuses_the_download(): void
    {
        $this->withTemporaryPassword('rodyti', now()->addDays(7));

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertSee('name="password"', false));

        $this->post($this->urlOf($this->album), ['password' => 'rodyti'])->assertRedirect($this->urlOf($this->album));

        $this->get($this->urlOf($this->album))->assertOk()->assertSee($this->previewOf($this->photo, 'thumb'), false);
        $this->get($this->photoUrlOf($this->photo))->assertOk()
            ->assertSee($this->previewOf($this->photo, 'view'), false)
            ->assertDontSee('id="photo-save"', false)
            ->assertDontSee('id="photo-config"', false)
            ->assertDontSee('/download', false);

        // Atskira patikra „gali atsisiųsti“ abiem atsakymo pavidalams (4b peržiūros 2 radinys).
        $this->assertNoPreviews($this->get($this->downloadUrlOf($this->photo))->assertForbidden());
        $this->assertNoPreviews($this->getJson($this->downloadUrlOf($this->photo))->assertForbidden()->assertJsonMissingPath('url'));
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_an_expired_temporary_password_closes_the_gallery_even_for_guests_who_typed_it(): void
    {
        $this->withTemporaryPassword('rodyti', now()->addDay());
        $this->post($this->urlOf($this->album), ['password' => 'rodyti']);
        $this->get($this->urlOf($this->album))->assertOk()->assertSee($this->previewOf($this->photo, 'thumb'), false);

        $this->travel(25)->hours();

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertForbidden()
            ->assertSee('Galerija uždaryta', false)
            ->assertDontSee('name="password"', false));
        $this->assertNoPreviews($this->get($this->photoUrlOf($this->photo))->assertForbidden());

        $this->flushSession();
        $this->post($this->urlOf($this->album), ['password' => 'rodyti'])->assertSessionHasErrors('password');
    }

    public function test_a_temporary_gallery_without_an_end_date_is_closed(): void
    {
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('rodyti'),
            'temp_password_expires_at' => null,
        ])->save();

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertForbidden());
    }

    public function test_the_permanent_and_the_temporary_password_do_not_stand_in_for_each_other(): void
    {
        $this->album->forceFill(['password_hash' => Hash::make('pilnas')])->save();
        $this->withTemporaryPassword('rodyti', now()->addDays(7));

        // Laikiname režime nuolatinis slaptažodis nepriimamas.
        $this->post($this->urlOf($this->album), ['password' => 'pilnas'])->assertSessionHasErrors('password');

        // Laikinu slaptažodžiu įėjęs svečias, fotografui perjungus į slaptažodį, atsisiuntimo teisės negauna.
        $this->post($this->urlOf($this->album), ['password' => 'rodyti'])->assertSessionHasNoErrors();
        $this->album->forceFill(['access_mode' => AccessMode::Password])->save();

        $this->assertNoPreviews($this->get($this->urlOf($this->album))->assertSee('name="password"', false));
        $this->get($this->downloadUrlOf($this->photo))->assertRedirect($this->urlOf($this->album));
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_the_password_hashes_never_leave_the_model(): void
    {
        $this->withPassword('slaptas');
        $this->withTemporaryPassword('rodyti', now()->addDay());

        $this->assertArrayNotHasKey('password_hash', $this->album->toArray());
        $this->assertArrayNotHasKey('temp_password_hash', $this->album->toArray());
    }

    // ------------------------------------------------------------ pagalbinės

    private function withPassword(string $password): void
    {
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make($password)])->save();
    }

    private function withTemporaryPassword(string $password, DateTimeInterface $until): void
    {
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make($password),
            'temp_password_expires_at' => $until,
        ])->save();
    }

    private function previewOf(Photo $photo, string $variant): string
    {
        return app(PreviewStore::class)->url($this->keyOf($photo, $variant));
    }

    /**
     * Priėmimo 5 punktas: atsakyme nėra nė vieno šio albumo peržiūros rakto (p/{albumas}/…, B-02 0.2) – nei
     * tinklelio, nei viršelio, nei kitos nuotraukos išankstinio krovimo, nei peradresavimo adrese.
     */
    private function assertNoPreviews(TestResponse $response): void
    {
        $everything = $response->getContent().' '.$response->headers->get('Location');

        $this->assertStringNotContainsString('p/'.$this->album->id.'/', $everything);
    }
}
