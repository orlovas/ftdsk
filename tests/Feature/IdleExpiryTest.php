<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\Plan;
use App\Exceptions\ApiTokenIssuerRevoked;
use App\Http\DeviceCookie;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\DeviceSession;
use App\Models\Invite;
use App\Models\LoginToken;
use App\Services\AlbumCreator;
use App\Services\ApiTokens;
use App\Services\LoginLinkActivator;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Įrenginys ir Lightroom tokenas nustoja galioti, kai nenaudojami ftdsk.device.idle_days dienų; įrenginiai paskyros
 * be el. pašto – ne (ji neturėtų kaip prisijungti iš naujo).
 */
class IdleExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_device_used_179_days_ago_still_works(): void
    {
        $device = $this->signedInWithEmail();
        $this->idle($device, 179);

        $this->asDevice($device)->get(route('app.albums'))->assertOk();
    }

    public function test_a_device_unused_for_181_days_is_signed_out_and_the_browser_storage_is_cleared(): void
    {
        $device = $this->signedInWithEmail();
        $this->idle($device, 181);

        $response = $this->asDevice($device)->get(route('app.albums'))->assertUnauthorized();

        $response->assertHeader('Clear-Site-Data', '"storage"');
        $response->assertCookieExpired(DeviceCookie::name());
        $this->assertNull(DeviceSession::findActiveByToken($device));
    }

    public function test_a_401_without_a_device_cookie_does_not_clear_the_storage(): void
    {
        $this->get(route('app.albums'))->assertUnauthorized()->assertHeaderMissing('Clear-Site-Data');
    }

    public function test_a_device_never_seen_is_counted_from_its_creation(): void
    {
        $device = $this->signedInWithEmail();
        $this->row($device)->forceFill(['last_seen_at' => null, 'created_at' => now()->subDays(179)])->save();

        $this->assertNotNull(DeviceSession::findActiveByToken($device));

        $this->row($device)->forceFill(['created_at' => now()->subDays(181)])->save();

        $this->assertNull(DeviceSession::findActiveByToken($device));
    }

    public function test_a_device_of_an_account_without_email_does_not_expire(): void
    {
        $device = $this->signIn();
        $this->assertNull($this->accountOf($device)->email);
        $this->idle($device, 181);

        $this->asDevice($device)->get(route('app.albums'))->assertOk();
    }

    public function test_an_expired_device_does_not_take_a_place_on_the_invite_or_in_the_account(): void
    {
        $issued = $this->issueInvite();
        $first = $this->activateInvite($issued['token']);
        $this->giveEmail($this->accountOf($first));
        $this->activateInvite($issued['token']);
        $this->activateInvite($issued['token']);
        $invite = Invite::findByToken($issued['token']);
        $this->assertNotNull($invite);
        $this->assertSame(3, $invite->devicesInUse());

        $this->idle($first, 181);

        $this->assertSame(2, $invite->devicesInUse());
        $this->assertCount(0, app(LoginLinkActivator::class)->devicesToReplace($this->accountOfInvite($invite)));
        $this->activateInvite($issued['token']);
        $this->assertSame(3, $invite->devicesInUse());
    }

    public function test_the_cabinet_does_not_list_an_expired_device(): void
    {
        $issued = $this->issueInvite();
        $laptop = $this->activateInvite($issued['token']);
        $phone = $this->activateInvite($issued['token']);
        $this->giveEmail($this->accountOf($laptop));
        $this->idle($phone, 181);

        $this->asDevice($laptop)->get(route('app.devices'))->assertOk()
            ->assertDontSee(route('app.devices.revoke', ['device' => $this->row($phone)->id]), false);
    }

    public function test_signing_out_this_device_ends_the_session_and_clears_the_storage(): void
    {
        $device = $this->signedInWithEmail();
        $session = $this->startStoredSession();

        $response = $this->asDevice($device)
            ->withCookie((string) config('session.cookie'), $session)
            ->post(route('app.devices.revoke', ['device' => $this->row($device)->id]));

        $response->assertRedirect(route('home'))->assertHeader('Clear-Site-Data', '"storage"');
        $this->assertSessionRowGone($session);
    }

    public function test_the_login_link_starts_a_new_session(): void
    {
        $account = $this->accountOf($this->signedInWithEmail());
        $link = SecretToken::generate();
        LoginToken::query()->create([
            'account_id' => $account->id,
            'token_hash' => SecretToken::hash($link),
            'expires_at' => now()->addMinutes(10),
        ]);
        $session = $this->startStoredSession();

        $this->asNewBrowser()->withCookie((string) config('session.cookie'), $session)
            ->post(route('login.activate', ['token' => $link]))
            ->assertRedirect(route('app.albums'));

        $this->assertSessionRowGone($session);
    }

    public function test_the_invite_starts_a_new_session(): void
    {
        $issued = $this->issueInvite();
        $session = $this->startStoredSession();

        $this->asNewBrowser()->withCookie((string) config('session.cookie'), $session)
            ->post(route('invite.activate', ['token' => $issued['token']]))
            ->assertRedirect(route('app.albums'));

        $this->assertSessionRowGone($session);
    }

    public function test_the_gallery_password_drops_the_old_session(): void
    {
        $account = $this->accountOf($this->activateInvite($this->issueInvite(slug: 'jonas')['token']));
        $album = app(AlbumCreator::class)->createDraft($account, 'Vestuvės');
        $album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas'), 'published_at' => now()])->save();
        $session = $this->startStoredSession();

        $this->asNewBrowser()->withCookie((string) config('session.cookie'), $session)
            ->post(route('gallery.unlock', ['photographer' => 'jonas', 'gallery' => $album->slug]), ['password' => 'slaptas'])
            ->assertRedirect();

        $this->assertSessionRowGone($session);
    }

    public function test_reopening_the_invite_after_idle_devices_does_not_bring_back_a_cleared_plan_end(): void
    {
        $invite = $this->issueInvite(Plan::Plus);
        $invite['invite']->forceFill(['plan_until' => now()->addYear(), 'expires_at' => now()->addDays(200)])->save();
        $device = $this->activateInvite($invite['token']);
        $account = $this->accountOf($device);
        $this->assertNotNull($account->plan_until);

        // Operatorius pabaigą išvalė; visi įrenginiai vėliau tapo nebegaliojantys dėl nenaudojimo.
        $account->forceFill(['plan_until' => null])->save();
        $this->idle($device, 181);
        $this->activateInvite($invite['token']);

        $this->assertNull($account->refresh()->plan_until);
    }

    public function test_the_download_pin_and_the_favorites_email_drop_the_old_session(): void
    {
        $account = $this->accountOf($this->activateInvite($this->issueInvite(slug: 'jonas')['token']));
        $album = app(AlbumCreator::class)->createDraft($account, 'Vestuvės');
        $album->forceFill(['download_pin_encrypted' => '0427', 'published_at' => now()])->save();
        $address = ['photographer' => 'jonas', 'gallery' => $album->slug];

        foreach ([
            [route('gallery.pin.check', $address), ['pin' => '0427']],
            [route('gallery.favorites.guest', $address), ['email' => 'ona@example.test']],
        ] as [$url, $input]) {
            $session = $this->startStoredSession();

            $this->asNewBrowser()->withCookie((string) config('session.cookie'), $session)->post($url, $input)
                ->assertSessionHasNoErrors();

            $this->assertSessionRowGone($session);
            DB::table('sessions')->delete();
        }
    }

    public function test_the_devices_and_lightroom_pages_say_after_how_long(): void
    {
        $device = $this->signedInWithEmail();
        $days = (int) config('ftdsk.device.idle_days');

        $this->assertSame(180, $days);
        $this->asDevice($device)->get(route('app.devices'))->assertSee(__('ftdsk.devices.idle_note', ['days' => $days]));
        $this->asDevice($device)->get(route('app.lightroom'))->assertSee(__('lightroom.idle_note', ['days' => $days]));
    }

    public function test_an_account_without_email_is_not_told_its_devices_expire(): void
    {
        $this->asDevice($this->signIn())->get(route('app.devices'))->assertOk()
            ->assertDontSee(__('ftdsk.devices.idle_note', ['days' => (int) config('ftdsk.device.idle_days')]));
    }

    public function test_a_lightroom_token_expires_after_180_days_without_use(): void
    {
        [$account, $token, $secret] = $this->token();

        $token->forceFill(['last_used_at' => now()->subDays(179)])->save();
        $this->api($secret)->assertOk();

        $token->forceFill(['last_used_at' => now()->subDays(181)])->save();
        $this->api($secret)->assertUnauthorized();

        // Tokenas, kuris niekada nenaudotas, skaičiuojamas nuo sukūrimo; el. pašto nebuvimas jo nesaugo.
        $token->forceFill(['last_used_at' => null, 'created_at' => now()->subDays(181)])->save();
        $this->assertNull($account->email);
        $this->api($secret)->assertUnauthorized();
    }

    public function test_an_expired_token_is_not_listed_and_does_not_count_towards_the_limit(): void
    {
        [$account, $token, , $deviceToken] = $this->token();
        $tokens = app(ApiTokens::class);
        $limit = (int) config('ftdsk.api.max_tokens');

        for ($i = 1; $i < $limit; $i++) {
            $tokens->issue($account, "Kompiuteris {$i}");
        }

        $token->forceFill(['created_at' => now()->subDays(181)])->save();
        $device = DeviceSession::query()->where('account_id', $account->id)->sole();

        $tokens->issue($account, 'Naujas');

        $this->assertSame($limit, $account->apiTokens()->active()->count());
        $this->assertSame($limit + 1, $account->apiTokens()->count());
        $this->asDevice($deviceToken)->get(route('app.lightroom'))->assertOk()
            ->assertViewHas('tokens', fn ($listed): bool => $listed->count() === $limit && ! $listed->contains($token));
        $this->assertNull($device->revoked_at);
    }

    public function test_an_expired_device_cannot_issue_a_token(): void
    {
        $device = $this->signedInWithEmail();
        $row = $this->row($device);
        $this->idle($device, 181);

        $this->expectException(ApiTokenIssuerRevoked::class);

        app(ApiTokens::class)->issue($row->account, 'Studija', $row);
    }

    private function signedInWithEmail(): string
    {
        $device = $this->signIn();
        $this->giveEmail($this->accountOf($device));

        return $device;
    }

    private function giveEmail(Account $account): void
    {
        $account->forceFill(['email' => 'jonas@example.test', 'email_verified_at' => now()])->save();
    }

    private function accountOfInvite(Invite $invite): Account
    {
        return Account::query()->findOrFail($invite->refresh()->account_id);
    }

    private function row(string $deviceToken): DeviceSession
    {
        return DeviceSession::query()->where('token_hash', SecretToken::hash($deviceToken))->sole();
    }

    private function idle(string $deviceToken, int $days): void
    {
        $this->row($deviceToken)->forceFill(['last_seen_at' => now()->subDays($days), 'created_at' => now()->subDays($days)])->save();
    }

    /**
     * @return array{0: Account, 1: ApiToken, 2: string, 3: string}
     */
    private function token(): array
    {
        $deviceToken = $this->signIn();
        $account = $this->accountOf($deviceToken);
        $issued = app(ApiTokens::class)->issue($account, 'Studija');

        return [$account, $issued['token'], $issued['secret'], $deviceToken];
    }

    private function api(string $secret): TestResponse
    {
        return $this->asNewBrowser()->withHeader('Authorization', 'Bearer '.$secret)->getJson('/api/v1/me');
    }

    /** Sesija duomenų bazėje, kaip serveryje: tik taip matyti, ar sena eilutė ištrinta, o ne tik pakeistas numeris. */
    private function startStoredSession(): string
    {
        config(['session.driver' => 'database']);
        $id = str_repeat('a', 40);
        DB::table('sessions')->insert(['id' => $id, 'payload' => base64_encode(serialize(['_token' => 'x'])), 'last_activity' => now()->getTimestamp()]);

        return $id;
    }

    private function assertSessionRowGone(string $id): void
    {
        $this->assertFalse(DB::table('sessions')->where('id', $id)->exists(), 'The old session row is still there.');
    }
}
