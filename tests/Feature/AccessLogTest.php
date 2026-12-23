<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\Plan;
use App\Models\Invite;
use App\Models\LoginToken;
use App\Services\ApiTokens;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Prieigos įvykiai programos žurnale: įvykio vardas ir tik id (be IP, el. pašto, žetonų ir slaptažodžių).
 */
class AccessLogTest extends TestCase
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

    public function test_an_invite_activation_is_logged_with_ids_only(): void
    {
        $token = $this->issueInvite()['token'];
        Log::spy();

        $account = $this->accountOf($this->activateInvite($token));

        Log::shouldHaveReceived('info')->with('access.invite', [
            'invite' => Invite::findByToken($token)?->id,
            'account' => $account->id,
        ])->once();
    }

    public function test_a_login_by_link_is_logged(): void
    {
        $token = SecretToken::generate();
        LoginToken::query()->create([
            'account_id' => $this->account->id,
            'token_hash' => SecretToken::hash($token),
            'expires_at' => now()->addMinutes(30),
        ]);
        Log::spy();

        $this->asNewBrowser()->post(route('login.activate', ['token' => $token]))->assertRedirect(route('app.albums'));

        Log::shouldHaveReceived('info')->with('access.login_link', ['account' => $this->account->id])->once();
    }

    public function test_a_refused_api_token_is_logged_and_a_request_without_one_is_not(): void
    {
        $secret = app(ApiTokens::class)->issue($this->account, 'MacBook')['secret'];
        Log::spy();

        $this->asNewBrowser()->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken($secret)->getJson('/api/v1/me')->assertOk();
        Log::shouldNotHaveReceived('warning');

        $this->withToken(str_repeat('a', 64))->getJson('/api/v1/me')->assertUnauthorized();
        Log::shouldHaveReceived('warning')->with('access.api_token_refused')->once();
    }

    public function test_a_wrong_gallery_password_and_pin_are_logged(): void
    {
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas'), 'download_pin_encrypted' => '0427'])->save();
        Log::spy();

        $this->post($this->urlOf($this->album), ['password' => 'ne tas'])->assertSessionHasErrors('password');
        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect();
        $pin = route('gallery.pin.check', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);
        $this->post($pin, ['pin' => '1111'])->assertSessionHasErrors('pin');
        $this->post($pin, ['pin' => '0427'])->assertRedirect();

        Log::shouldHaveReceived('warning')->with('access.gallery_password_wrong', ['album' => $this->album->id])->once();
        Log::shouldHaveReceived('warning')->with('access.gallery_pin_wrong', ['album' => $this->album->id])->once();
    }

    public function test_reaching_for_another_accounts_album_is_logged_in_the_cabinet_and_the_api(): void
    {
        $stranger = $this->signIn();
        $account = $this->accountOf($stranger);
        $secret = app(ApiTokens::class)->issue($account, 'MacBook')['secret'];
        Log::spy();

        $this->asDevice($stranger)->get(route('app.albums.show', ['album' => $this->album->id]))->assertNotFound();
        $this->asNewBrowser()->withToken($secret)->getJson('/api/v1/albums/'.$this->album->id)->assertNotFound();

        $ids = ['account' => $account->id, 'album' => $this->album->id];
        Log::shouldHaveReceived('warning')->with('access.album_refused', $ids)->once();
        Log::shouldHaveReceived('warning')->with('access.api_album_refused', $ids)->once();
    }

    public function test_pages_of_a_password_gallery_are_not_stored_and_an_open_gallery_is_left_alone(): void
    {
        $photo = $this->ready('a.jpg');

        $this->album->forceFill(['access_mode' => AccessMode::Open])->save();
        $open = (string) $this->get($this->urlOf($this->album))->assertOk()->headers->get('Cache-Control');
        $this->assertStringNotContainsString('no-store', $open);

        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $this->assertNotStored($this->get($this->urlOf($this->album))->assertOk());

        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect();
        $this->assertNotStored($this->get($this->urlOf($this->album))->assertOk());
        $this->assertNotStored($this->get($this->photoUrlOf($photo))->assertOk());
        $this->assertNotStored($this->get(route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]))->assertOk());
    }

    public function test_the_pages_of_a_temporary_password_gallery_are_not_stored_also_after_it_expires(): void
    {
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->assertNotStored($this->get($this->urlOf($this->album))->assertOk());

        $this->travel(2)->days();
        $this->assertNotStored($this->get($this->urlOf($this->album))->assertForbidden());
    }

    public function test_reaching_the_attempt_limit_is_logged_once(): void
    {
        config(['ftdsk.gallery_access.max_attempts' => 2, 'ftdsk.download_pin.max_attempts' => 2]);
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas'), 'download_pin_encrypted' => '0427'])->save();
        Log::spy();

        foreach (range(1, 5) as $i) {
            $this->post($this->urlOf($this->album), ['password' => 'ne tas'])->assertSessionHasErrors('password');
        }

        $this->travel((int) config('ftdsk.gallery_access.decay_seconds') + 1)->seconds();
        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect();
        $pin = route('gallery.pin.check', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);

        foreach (range(1, 5) as $i) {
            $this->post($pin, ['pin' => '1111'])->assertSessionHasErrors('pin');
        }

        Log::shouldHaveReceived('warning')->with('access.gallery_password_limit', ['album' => $this->album->id])->once();
        Log::shouldHaveReceived('warning')->with('access.gallery_pin_limit', ['album' => $this->album->id])->once();
        Log::shouldHaveReceived('warning')->with('access.gallery_password_wrong', ['album' => $this->album->id])->twice();
    }

    public function test_a_password_sent_to_a_gallery_without_one_is_not_logged(): void
    {
        $this->album->forceFill(['access_mode' => AccessMode::Open])->save();
        Log::spy();

        $this->post($this->urlOf($this->album), ['password' => 'bet koks'])->assertSessionHasErrors('password');

        Log::shouldNotHaveReceived('warning');
    }

    public function test_the_pin_and_raw_pages_and_the_opened_temporary_gallery_are_not_stored(): void
    {
        $this->ready('a.jpg');
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas'), 'raw_for_guests' => true])->save();
        $address = ['photographer' => 'jonas', 'gallery' => $this->album->slug];

        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect();
        $this->assertNotStored($this->get(route('gallery.raw', $address))->assertOk());
        $this->album->forceFill(['download_pin_encrypted' => '0427'])->save();
        $this->assertNotStored($this->get(route('gallery.pin', $address))->assertOk());

        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas'])->assertRedirect();
        $this->assertNotStored($this->get($this->urlOf($this->album))->assertOk()->assertDontSee('name="password"', false));
    }

    /** @param TestResponse<Response> $response */
    private function assertNotStored($response): void
    {
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
