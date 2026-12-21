<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Account;
use App\Models\Album;
use App\Services\PhotoTransitions;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * B-02, PR 4 (4e-1): „Įkėlimas: baigta“ – galerijos adresas nuo albumo sukūrimo, būsena ir tekstas klientui
 * (D-074, D-122). Naršyklės dalis (public/js/share.js) tikrinama tik ranka.
 */
class GalleryShareTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->account->slug = 'jonas';
        $this->account->email = 'jonas@example.com';
        $this->account->save();
    }

    public function test_the_gallery_address_is_known_as_soon_as_the_album_is_created(): void
    {
        $response = $this->asDevice($this->device)
            ->postJson(route('app.albums.store'), ['title' => 'Vestuvės'])
            ->assertCreated();

        $album = Album::query()->sole();
        $url = $this->urlOf($album);

        // Tuščias albumas savaime nebus paskelbtas: nėra nei ko laukti, nei ko siųsti klientui.
        $response->assertJsonPath('share.url', $url)
            ->assertJsonPath('share.state', __('ftdsk.share.state.empty'))
            ->assertJsonPath('share.waiting', false)
            ->assertJsonPath('share.needs_email', false)
            ->assertJsonPath('share.message', null)
            ->assertJsonPath('share.status_url', route('app.albums.share', ['album' => $album->id]));
    }

    public function test_a_gallery_being_uploaded_is_waited_for_and_has_a_client_message(): void
    {
        $album = $this->albumWithPhoto();

        $response = $this->share($album)->assertOk()
            ->assertJsonPath('state', __('ftdsk.share.state.preparing'))
            ->assertJsonPath('waiting', true);
        $this->assertStringContainsString($this->urlOf($album), $response->json('message'));
    }

    public function test_an_empty_album_without_an_email_asks_for_it_too(): void
    {
        $this->account->forceFill(['email' => null])->save();

        $this->share($this->album())->assertOk()
            ->assertJsonPath('state', __('ftdsk.share.state.empty_needs_email'))
            ->assertJsonPath('needs_email', true)
            ->assertJsonPath('waiting', false);
    }

    public function test_a_published_gallery_with_failed_photos_says_so(): void
    {
        $album = $this->album();
        $album->forceFill(['published_at' => now()])->save();
        $this->failedPhoto($album);

        $this->share($album)->assertOk()
            ->assertJsonPath('state', __('ftdsk.share.state.incomplete'))
            ->assertJsonPath('waiting', false);
    }

    public function test_a_published_gallery_is_reported_as_working(): void
    {
        $album = $this->album();
        $album->forceFill(['published_at' => now()])->save();

        $this->share($album)->assertOk()
            ->assertJsonPath('state', __('ftdsk.share.state.published'))
            ->assertJsonPath('waiting', false);
    }

    public function test_new_photos_in_a_published_gallery_are_reported_as_still_being_prepared(): void
    {
        $album = $this->album();
        $album->forceFill(['published_at' => now()])->save();
        app(PhotoTransitions::class)->startUpload($album, new DeclaredFile('a.jpg', 1000), now()->addHour());

        $this->share($album)->assertOk()
            ->assertJsonPath('state', __('ftdsk.share.state.updating'))
            ->assertJsonPath('waiting', true);
    }

    public function test_without_an_email_the_photographer_is_asked_for_it(): void
    {
        $this->account->forceFill(['email' => null])->save();

        $this->share($this->albumWithPhoto())->assertOk()
            ->assertJsonPath('needs_email', true)
            ->assertJsonPath('state', __('ftdsk.share.state.needs_email'))
            // Savaime niekas nepasikeis, todėl naršyklė pakartotinai neklausia.
            ->assertJsonPath('waiting', false);
    }

    public function test_without_a_photographer_address_there_is_no_link_and_no_message(): void
    {
        $this->account->forceFill(['slug' => null])->save();

        $this->share($this->album())->assertOk()
            ->assertJsonPath('url', null)
            ->assertJsonPath('message', null)
            ->assertJsonPath('waiting', false)
            ->assertJsonPath('state', __('ftdsk.share.state.no_address'));
    }

    public function test_an_album_where_every_photo_failed_is_not_waited_for(): void
    {
        // Be el. pašto taip pat: jo nurodymas tokios galerijos nepaskelbtų.
        $this->account->forceFill(['email' => null])->save();
        $album = $this->album();
        $this->failedPhoto($album);

        $this->share($album)->assertOk()
            ->assertJsonPath('state', __('ftdsk.share.state.nothing_to_show'))
            ->assertJsonPath('message', null)
            ->assertJsonPath('needs_email', false)
            ->assertJsonPath('waiting', false);
    }

    public function test_the_message_for_a_password_gallery_mentions_the_password_without_revealing_it(): void
    {
        $album = $this->albumWithPhoto();
        $album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('labai-slapta')])->save();

        $message = $this->share($album)->assertOk()->json('message');

        $this->assertSame(__('ftdsk.share.message.password', ['url' => $this->urlOf($album)]), $message);
        $this->assertStringNotContainsString('labai-slapta', $message);
    }

    public function test_the_message_for_a_temporary_password_gives_the_end_date_and_promises_no_download(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $album = $this->albumWithPhoto();
        $album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('perziurai'),
            'temp_password_expires_at' => now()->addDays(7),
        ])->save();

        $message = $this->share($album)->assertOk()->json('message');

        // Vilniaus laiku (UTC+2 žiemą).
        $this->assertStringContainsString('2026-12-08 12:00', $message);
        $this->assertStringNotContainsString('išsaugoti', $message);
    }

    public function test_the_message_mentions_the_download_pin_without_revealing_it(): void
    {
        $album = $this->albumWithPhoto();
        $album->forceFill(['download_pin_encrypted' => '7391'])->save();

        $message = $this->share($album)->assertOk()->json('message');

        $this->assertSame(__('ftdsk.share.message.open', ['url' => $this->urlOf($album)]).' '.__('ftdsk.share.message_pin'), $message);
        $this->assertStringNotContainsString('7391', $message);

        // Laikinas slaptažodis atsisiųsti neleidžia (D-139), todėl apie PIN nekalbama.
        $album->forceFill(['access_mode' => AccessMode::Temporary, 'temp_password_hash' => Hash::make('perziurai'), 'temp_password_expires_at' => now()->addDay()])->save();
        $this->assertStringNotContainsString('PIN', $this->share($album)->json('message'));
    }

    public function test_a_gallery_closed_to_guests_gets_no_client_message(): void
    {
        $album = $this->albumWithPhoto();

        foreach ([AccessMode::Closed, AccessMode::Password] as $mode) {
            // Režimas „su slaptažodžiu“ be slaptažodžio svečiui taip pat uždarytas.
            $album->forceFill(['access_mode' => $mode, 'published_at' => null])->save();

            $this->share($album)->assertOk()
                ->assertJsonPath('state', __('ftdsk.share.state.preparing_closed'))
                ->assertJsonPath('message', null);

            $album->forceFill(['published_at' => now()])->save();

            $this->share($album)->assertOk()
                ->assertJsonPath('state', __('ftdsk.share.state.closed'))
                ->assertJsonPath('message', null);
        }
    }

    public function test_the_album_screen_carries_the_share_block(): void
    {
        $album = $this->album();

        $this->asDevice($this->device)->get(route('app.albums.show', ['album' => $album->id]))->assertOk()
            ->assertSee('id="share-url"', false)
            ->assertSee(__('ftdsk.share.copy_link'))
            ->assertSee(__('ftdsk.share.copy_text'))
            ->assertSee('js/share.js', false);
    }

    public function test_another_account_cannot_ask_about_the_album(): void
    {
        $album = $this->album();

        $this->asDevice($this->signIn())->getJson(route('app.albums.share', ['album' => $album->id]))->assertNotFound();
        $this->asNewBrowser()->getJson(route('app.albums.share', ['album' => $album->id]))->assertUnauthorized();
    }

    private function album(): Album
    {
        $id = $this->asDevice($this->device)
            ->postJson(route('app.albums.store'), ['title' => 'Vestuvės'])
            ->assertCreated()
            ->json('id');

        return Album::query()->findOrFail($id);
    }

    private function albumWithPhoto(): Album
    {
        $album = $this->album();
        app(PhotoTransitions::class)->startUpload($album, new DeclaredFile('a.jpg', 1000), now()->addHour());

        return $album;
    }

    private function failedPhoto(Album $album): void
    {
        $transitions = app(PhotoTransitions::class);
        // Objekto saugykloje nėra, todėl patvirtinimas nuotrauką pažymi „failed“.
        $transitions->verifyUpload($transitions->startUpload($album, new DeclaredFile('b.jpg', 1000), now()->addHour()));
    }

    private function urlOf(Album $album): string
    {
        return route('gallery.show', ['photographer' => 'jonas', 'gallery' => $album->slug]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function share(Album $album): TestResponse
    {
        return $this->asDevice($this->device)->getJson(route('app.albums.share', ['album' => $album->id]));
    }
}
