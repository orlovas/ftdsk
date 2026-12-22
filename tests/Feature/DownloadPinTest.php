<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\GuestEmailAsk;
use App\Enums\Plan;
use App\Enums\ZipVariant;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Preview;
use App\Models\RawFile;
use App\Models\ZipPart;
use App\Services\GalleryAccess;
use App\Services\RawTransitions;
use App\Storage\PreviewStore;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * PIN atsisiuntimui, svečio pusė (D-446…D-449): be PIN neišduodama nė viena failo nuoroda, o peržiūra ir širdelės veikia.
 * Fotografo forma – AlbumPinTest.
 */
class DownloadPinTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    private ZipPart $original;

    private ZipPart $web;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->uploaded('IMG_1.jpg');
        $this->withWebSize($this->photo);
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
        // Web dalis statoma tik tada, kai originalų dalys jau paruoštos.
        $this->original = $this->builtPart(ZipVariant::Original);
        $this->web = $this->builtPart(ZipVariant::Web);
        $this->setPin('0427');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    // ------------------------------------------------------------ be PIN

    public function test_without_the_pin_a_browser_is_sent_to_the_pin_form_from_every_download(): void
    {
        foreach ($this->photoDownloads() + $this->zipDownloads() as $name => $wanted) {
            $response = $this->get($wanted)->assertRedirect($this->pinUrl());
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $name);
        }

        $this->assertNothingIssued();
    }

    public function test_without_the_pin_a_script_gets_403_with_a_code_and_no_link(): void
    {
        foreach ($this->photoDownloads() + $this->zipDownloads() as $wanted) {
            $this->getJson($wanted)->assertForbidden()->assertJsonPath('error', 'download_pin_required')->assertJsonMissingPath('url');
        }

        // Ar nuotrauka yra, be PIN nesakoma: atsakymas tas pats.
        $this->getJson(route('gallery.photo.download', $this->address(['photo' => str_repeat('0', 26)])))
            ->assertForbidden()->assertJsonPath('error', 'download_pin_required');

        $this->assertNothingIssued();
    }

    public function test_viewing_and_hearts_work_without_the_pin(): void
    {
        $this->get($this->urlOf($this->album))->assertOk()->assertSee($this->keyOf($this->photo, 'thumb'));
        $this->get($this->photoUrlOf($this->photo))->assertOk()->assertSee($this->keyOf($this->photo, 'view'));

        $this->postJson(route('gallery.favorites.guest', $this->address()), ['email' => 'ona@example.test'])->assertOk();
        $this->putJson(route('gallery.favorites.mark', $this->address(['photo' => $this->photo->id])))->assertOk();
    }

    public function test_a_gallery_without_a_pin_works_as_before(): void
    {
        $this->setPin(null);

        $this->assertEverythingDownloads();
        $this->get($this->pinUrl())->assertRedirect($this->urlOf($this->album));
    }

    // ------------------------------------------------------------ su PIN

    public function test_after_the_right_pin_everything_downloads(): void
    {
        $this->enter('0427')->assertRedirect($this->urlOf($this->album))->assertSessionHasNoErrors();

        $this->assertEverythingDownloads();
        $this->get($this->pinUrl())->assertRedirect($this->urlOf($this->album));
    }

    public function test_the_guest_returns_to_the_page_the_download_was_on(): void
    {
        $zip = route('gallery.zip', $this->address());

        foreach ([
            $this->photoDownloads()['original'] => $this->photoUrlOf($this->photo),
            $this->photoDownloads()['web'] => $this->photoUrlOf($this->photo),
            $zip => $zip,
            $this->zipDownloads()['part'] => $zip,
            $this->zipDownloads()['web part'] => $zip.'?size=web',
        ] as $wanted => $page) {
            $this->flushSession();
            $this->get($wanted)->assertRedirect($this->pinUrl());
            $this->enter('0427')->assertRedirect($page);
        }
    }

    public function test_the_form_is_a_noindex_page_without_previews(): void
    {
        $this->get($this->pinUrl())->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('name="pin"', false)
            ->assertDontSee('0427')
            ->assertDontSee($this->keyOf($this->photo, 'thumb'));
    }

    public function test_a_wrong_pin_opens_nothing_and_every_wrong_value_gets_the_same_answer(): void
    {
        config(['ftdsk.download_pin.max_attempts' => 100]);

        foreach (['0428', '9999', '427', '', '04270', 'abcd', ['0427']] as $wrong) {
            $this->enter($wrong)->assertRedirect($this->pinUrl())->assertSessionHasErrors(['pin' => __('ftdsk.gallery.pin.wrong')]);
            $this->assertArrayNotHasKey('pin', (array) session('_old_input'));
        }

        // PIN tik iš formos turinio: adrese jis patektų į serverių žurnalus.
        $this->post($this->pinUrl().'?pin=0427')->assertSessionHasErrors('pin');

        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden();
        $this->assertNothingIssued();
    }

    public function test_a_new_pin_ends_the_permission_and_the_same_one_does_not(): void
    {
        $this->enter('0427');
        $this->setPin('0427');
        $this->getJson($this->downloadUrlOf($this->photo))->assertOk();

        $this->setPin('1111');
        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden();

        // Grąžintas senasis PIN – naujas nustatymas: leidimas negrįžta.
        $this->setPin('0427');
        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden();
    }

    public function test_the_pin_of_one_gallery_does_not_open_another(): void
    {
        $this->enter('0427');

        $other = $this->publishedAlbum('Krikštynos');
        $other->forceFill(['download_pin_encrypted' => '0427'])->save();

        $this->getJson(route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $other->slug]))
            ->assertForbidden()->assertJsonPath('error', 'download_pin_required');
    }

    public function test_the_session_id_changes_after_the_right_pin(): void
    {
        $this->get($this->pinUrl());
        $before = session()->getId();
        $this->enter('0427');

        $this->assertNotSame($before, session()->getId());
    }

    // ------------------------------------------------------------ bandymų riba

    public function test_after_too_many_attempts_even_the_right_pin_is_refused_until_the_time_passes(): void
    {
        for ($i = 0; $i < (int) config('ftdsk.download_pin.max_attempts'); $i++) {
            $this->enter('1111')->assertSessionHasErrors(['pin' => __('ftdsk.gallery.pin.wrong')]);
        }

        $minutes = (int) config('ftdsk.download_pin.decay_seconds') / 60;
        $this->enter('0427')->assertSessionHasErrors(['pin' => __('ftdsk.gallery.pin.too_many', ['minutes' => $minutes])]);

        // Nauja sesija (išvalyti slapukai) naujų bandymų neduoda, kitas tinklas – duoda.
        $this->flushSession();
        $this->enter('0427')->assertSessionHasErrors('pin');
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->post($this->pinUrl(), ['pin' => '0427'])->assertSessionHasNoErrors();

        $this->flushSession();
        $this->travel($minutes + 1)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->enter('0427')->assertSessionHasNoErrors();
    }

    public function test_changing_the_ipv6_network_inside_one_connection_gives_no_new_attempts(): void
    {
        // Namų ryšys gauna /56, tunelis – /48: keičiant /64, 10 000 variantų baigtųsi per kelias valandas.
        for ($i = 0; $i < (int) config('ftdsk.download_pin.max_attempts'); $i++) {
            $this->from6('2001:db8:1:'.dechex($i).'::1', '1111')->assertSessionHasErrors('pin');
        }

        $this->from6('2001:db8:1:ffff::1', '0427')->assertSessionHasErrors('pin');
        $this->from6('2001:db8:2::1', '0427')->assertSessionHasNoErrors();
    }

    public function test_an_album_loaded_without_the_pin_column_is_an_error_not_an_open_gallery(): void
    {
        $partial = Album::query()->select(['id', 'slug', 'access_mode'])->findOrFail($this->album->id);

        $this->expectException(LogicException::class);
        app(GalleryAccess::class)->needsPin($partial, session()->driver(), single: false, web: false);
    }

    public function test_the_right_pin_clears_the_attempts(): void
    {
        config(['ftdsk.download_pin.max_attempts' => 2]);

        foreach (range(1, 3) as $round) {
            $this->flushSession();
            $this->enter('1111')->assertSessionHasErrors('pin');
            $this->enter('0427')->assertSessionHasNoErrors();
        }
    }

    // ------------------------------------------------------------ du jungikliai (P2)

    public function test_single_photos_can_be_free_while_the_zip_needs_the_pin(): void
    {
        $this->album->forceFill(['pin_singles_free' => true])->save();

        foreach ($this->photoDownloads() as $wanted) {
            $this->get($wanted)->assertRedirect()->assertRedirectContains('http');
            $this->assertNotSame($this->pinUrl(), $this->get($wanted)->headers->get('Location'));
        }

        $this->getJson($this->photoDownloads()['original'])->assertOk()->assertJsonStructure(['url']);

        foreach ($this->zipDownloads() as $wanted) {
            $this->getJson($wanted)->assertForbidden()->assertJsonPath('error', 'download_pin_required');
        }
    }

    public function test_the_web_size_can_be_free_while_originals_need_the_pin(): void
    {
        $this->album->forceFill(['pin_web_free' => true])->save();

        $this->assertStringContainsString($this->keyOf($this->photo, 'web'), (string) $this->get($this->photoDownloads()['web'])->headers->get('Location'));
        $this->get($this->zipDownloads()['web list'])->assertOk();
        $this->assertNotSame($this->pinUrl(), $this->get($this->zipDownloads()['web part'])->assertRedirect()->headers->get('Location'));

        foreach ([$this->photoDownloads()['original'], $this->zipDownloads()['list'], $this->zipDownloads()['part']] as $wanted) {
            $this->getJson($wanted)->assertForbidden()->assertJsonPath('error', 'download_pin_required');
        }

        // Originalų dalis su „?size=web“ lieka originalų dalimi: failo nuorodos nėra.
        $issued = $this->originals->downloadUrlsIssued;
        $this->get(route('gallery.zip.download', $this->address(['part' => $this->original->id, 'size' => 'web'])))
            ->assertRedirect(route('gallery.zip', $this->address(['size' => 'web'])));
        $this->assertSame($issued, $this->originals->downloadUrlsIssued);
    }

    public function test_the_form_offers_the_free_web_zip_and_only_then(): void
    {
        $web = e(route('gallery.zip', $this->address(['size' => 'web'])));

        $this->get($this->zipDownloads()['list']);
        $this->get($this->pinUrl())->assertOk()->assertDontSee($web, false);

        $this->album->forceFill(['pin_web_free' => true])->save();
        $this->get($this->pinUrl())->assertOk()->assertSee($web, false);

        // Atėjus nuo vienos nuotraukos visos galerijos nesiūloma: web dydžio nuoroda yra jos puslapyje.
        $this->get($this->photoDownloads()['original']);
        $this->get($this->pinUrl())->assertOk()->assertDontSee($web, false);
    }

    public function test_a_gallery_that_has_no_web_size_asks_for_the_pin_even_with_size_web(): void
    {
        // Be web dydžio „?size=web“ rodo originalus, todėl jungiklis „web be PIN“ jų neatidaro.
        $this->album->forceFill(['pin_web_free' => true])->save();
        Preview::query()->where('variant', 'web')->delete();

        $this->getJson($this->zipDownloads()['web list'])->assertForbidden()->assertJsonPath('error', 'download_pin_required');
    }

    // ------------------------------------------------------------ kartu su kitomis taisyklėmis

    public function test_raw_files_need_the_pin_whatever_the_two_settings_say(): void
    {
        $raw = $this->offeredRaw();
        $this->album->forceFill(['pin_singles_free' => true, 'pin_web_free' => true])->save();
        $page = route('gallery.raw', $this->address());

        $this->getJson(route('gallery.raw.files', $this->address()))->assertForbidden()->assertJsonPath('error', 'download_pin_required');
        $this->getJson(route('gallery.raw.download', $this->address(['raw' => $raw->id])))->assertForbidden()->assertJsonPath('error', 'download_pin_required');
        $this->get($page)->assertRedirect($this->pinUrl());
        $this->assertNothingIssued();

        $this->enter('0427')->assertRedirect($page);
        $this->get($page)->assertOk();
        $this->getJson(route('gallery.raw.files', $this->address()))->assertOk();
        $this->getJson(route('gallery.raw.download', $this->address(['raw' => $raw->id])))->assertOk()->assertJsonStructure(['url']);
    }

    public function test_the_password_of_the_gallery_comes_before_the_pin(): void
    {
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();

        $this->get($this->pinUrl())->assertRedirect($this->urlOf($this->album));
        $this->enter('0427')->assertRedirect($this->urlOf($this->album));
        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertSessionHasNoErrors();

        // Įvestas prieš slaptažodį PIN neįsimintas.
        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden()->assertJsonPath('error', 'download_pin_required');
        $this->enter('0427')->assertSessionHasNoErrors();
        $this->getJson($this->downloadUrlOf($this->photo))->assertOk();
    }

    public function test_the_temporary_password_gives_no_download_even_with_the_pin(): void
    {
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
            'pin_singles_free' => true,
            'pin_web_free' => true,
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);

        $this->get($this->pinUrl())->assertForbidden();
        $this->enter('0427')->assertForbidden();

        foreach ($this->photoDownloads() + $this->zipDownloads() as $wanted) {
            $this->get($wanted)->assertForbidden();
            $this->getJson($wanted)->assertForbidden()->assertJsonMissingPath('error');
        }

        $this->assertNothingIssued();
    }

    public function test_the_pin_is_asked_before_the_email(): void
    {
        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Download])->save();

        $this->getJson($this->downloadUrlOf($this->photo))->assertJsonPath('error', 'download_pin_required');
        $this->enter('0427');
        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden()->assertJsonPath('error', 'download_email_required');

        // Naršyklėje – tas pats: po PIN klausiama adreso, po adreso duodamas failas.
        $this->get($this->downloadUrlOf($this->photo))->assertRedirect($this->urlOf($this->album))->assertSessionHas('guest_email_required');
        $this->postJson(route('gallery.favorites.guest', $this->address()), ['email' => 'ona@example.test'])->assertOk();
        $this->assertStringContainsString($this->photo->original_key, (string) $this->get($this->downloadUrlOf($this->photo))->headers->get('Location'));
    }

    public function test_a_closed_and_a_blocked_gallery_show_no_form(): void
    {
        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->get($this->pinUrl())->assertForbidden()->assertDontSee('name="pin"', false);

        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->get($this->pinUrl())->assertStatus(451);
        $this->enter('0427')->assertStatus(451);
    }

    public function test_the_form_works_on_the_subdomain(): void
    {
        $url = 'http://jonas.localhost:8000/'.$this->album->slug;

        $this->get($url.'/zip')->assertRedirect($url.'/pin');
        $this->post($url.'/pin', ['pin' => '0427'])->assertRedirect($url.'/zip');
        $this->get($url.'/zip')->assertOk();
    }

    // ------------------------------------------------------------ pagalbininkai

    private function setPin(?string $pin): void
    {
        $this->album->refresh()->forceFill(['download_pin_encrypted' => $pin])->save();
    }

    /**
     * @return TestResponse<Response>
     */
    private function enter(mixed $pin): TestResponse
    {
        return $this->post($this->pinUrl(), ['pin' => $pin]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function from6(string $ip, string $pin): TestResponse
    {
        $this->flushSession();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post($this->pinUrl(), ['pin' => $pin]);
    }

    private function pinUrl(): string
    {
        return $this->urlOf($this->album).'/pin';
    }

    /**
     * @return array{original: string, web: string}
     */
    private function photoDownloads(): array
    {
        return [
            'original' => $this->downloadUrlOf($this->photo),
            'web' => route('gallery.photo.web', $this->address(['photo' => $this->photo->id])),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function zipDownloads(): array
    {
        return [
            'list' => route('gallery.zip', $this->address()),
            'web list' => route('gallery.zip', $this->address(['size' => 'web'])),
            'part' => route('gallery.zip.download', $this->address(['part' => $this->original->id])),
            'web part' => route('gallery.zip.download', $this->address(['part' => $this->web->id, 'size' => 'web'])),
        ];
    }

    private function assertEverythingDownloads(): void
    {
        $this->getJson($this->photoDownloads()['original'])->assertOk()->assertJsonStructure(['url', 'name', 'type']);
        $this->assertStringContainsString($this->keyOf($this->photo, 'web'), (string) $this->get($this->photoDownloads()['web'])->headers->get('Location'));
        $this->get($this->zipDownloads()['list'])->assertOk();
        $this->get($this->zipDownloads()['web list'])->assertOk();

        $before = $this->originals->downloadUrlsIssued;
        $this->get($this->zipDownloads()['part'])->assertRedirect();
        $this->get($this->zipDownloads()['web part'])->assertRedirect();
        $this->assertSame($before + 2, $this->originals->downloadUrlsIssued);
    }

    private function assertNothingIssued(): void
    {
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    private function builtPart(ZipVariant $variant): ZipPart
    {
        $part = app(ZipReconciler::class)->reconcile($this->album)->firstOrFail(fn (ZipPart $part): bool => $part->variant === $variant);
        app(ZipPartBuilder::class)->build($part);

        return $part;
    }

    private function offeredRaw(): RawFile
    {
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $this->album->forceFill(['raw_for_guests' => true, 'access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $raws = app(RawTransitions::class);
        $raw = $raws->startUpload($this->album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($raw->original_key, 500);

        $raws->markVerified($raws->confirmUpload($raw), str_repeat('a', 64));

        return $raw->refresh();
    }

    private function withWebSize(Photo $photo): void
    {
        $body = 'web-bytes';
        $preview = new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = 'web';
        $preview->key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(hash('sha256', $body), 0, 16), 'jpg');
        $preview->bytes = strlen($body);
        $preview->save();
        app(PreviewStore::class)->put($preview->key, $body, 'image/jpeg');
        $photo->load('previews');
    }

    /**
     * @param  array<string, string>  $more
     * @return array<string, string>
     */
    private function address(array $more = []): array
    {
        return ['photographer' => 'jonas', 'gallery' => $this->album->slug] + $more;
    }
}
