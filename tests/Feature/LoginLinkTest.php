<?php

namespace Tests\Feature;

use App\Http\DeviceCookie;
use App\Models\Account;
use App\Models\DeviceSession;
use App\Models\LoginToken;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_the_link_does_not_connect_the_device(): void
    {
        $account = $this->accountWithEmail();
        $link = $this->link($account);

        $this->asNewBrowser()
            ->get(route('login.show', ['token' => $link]))
            ->assertOk()
            ->assertSee('jonas@example.com')
            ->assertSee(__('ftdsk.login.confirm.button'))
            ->assertDontSee($this->replacesText());

        $this->assertSame(1, DeviceSession::query()->count());
        $this->assertNull(LoginToken::query()->sole()->used_at);
    }

    public function test_pressing_the_button_connects_this_device_for_a_year(): void
    {
        $account = $this->accountWithEmail();

        $response = $this->asNewBrowser()->post(route('login.activate', ['token' => $this->link($account)]));

        $response->assertRedirect(route('app.albums'));
        $cookie = $response->getCookie(DeviceCookie::name());
        $this->assertNotNull($cookie);
        $this->assertGreaterThan(Carbon::now()->addDays(364)->getTimestamp(), $cookie->getExpiresTime());

        $device = DeviceSession::findActiveByToken($this->deviceTokenFrom($response));
        $this->assertNotNull($device);
        $this->assertSame($account->id, $device->account_id);
        $this->assertNull($device->invite_id);

        $this->asDevice($this->deviceTokenFrom($response))->get(route('app.albums'))->assertOk();
    }

    public function test_a_link_works_once_and_using_it_cancels_older_links(): void
    {
        $account = $this->accountWithEmail();
        $older = $this->link($account);
        $newer = $this->link($account);

        $this->asNewBrowser()->post(route('login.activate', ['token' => $newer]))->assertRedirect(route('app.albums'));

        foreach ([$newer, $older] as $link) {
            $this->asNewBrowser()
                ->get(route('login.show', ['token' => $link]))
                ->assertStatus(410)
                ->assertSee(__('ftdsk.login.unusable.expired'));

            $this->asNewBrowser()->post(route('login.activate', ['token' => $link]))->assertStatus(410);
        }

        $this->assertSame(2, DeviceSession::query()->whereNull('revoked_at')->count());
    }

    public function test_an_expired_or_unknown_link_connects_nothing(): void
    {
        $expired = $this->link($this->accountWithEmail(), Carbon::now()->subMinute());

        $this->asNewBrowser()->get(route('login.show', ['token' => $expired]))->assertStatus(410);
        $this->asNewBrowser()->post(route('login.activate', ['token' => $expired]))->assertStatus(410);

        $this->asNewBrowser()
            ->get(route('login.show', ['token' => 'no-such-token']))
            ->assertNotFound()
            ->assertSee(__('ftdsk.login.unusable.not_found'));
        $this->asNewBrowser()->post(route('login.activate', ['token' => 'no-such-token']))->assertNotFound();

        $this->assertSame(1, DeviceSession::query()->count());
    }

    public function test_at_the_device_limit_the_least_recently_seen_device_is_replaced(): void
    {
        $issued = $this->issueInvite(slug: 'jonas');
        $oldest = $this->activateInvite($issued['token']);
        $middle = $this->activateInvite($issued['token']);
        $newest = $this->activateInvite($issued['token']);

        foreach ([$oldest => 3, $middle => 2, $newest => 1] as $token => $daysAgo) {
            DeviceSession::findActiveByToken($token)?->forceFill(['last_seen_at' => Carbon::now()->subDays($daysAgo)])->save();
        }

        $account = $this->accountOf($oldest);
        $account->forceFill(['email' => 'jonas@example.com'])->save();
        $link = $this->link($account);

        $this->asNewBrowser()->get(route('login.show', ['token' => $link]))->assertSee($this->replacesText());

        $response = $this->asNewBrowser()->post(route('login.activate', ['token' => $link]));
        $response->assertRedirect(route('app.albums'));

        $this->asDevice($oldest)->get(route('app.albums'))->assertUnauthorized();
        $this->asDevice($middle)->get(route('app.albums'))->assertOk();
        $this->asDevice($newest)->get(route('app.albums'))->assertOk();
        $this->asDevice($this->deviceTokenFrom($response))->get(route('app.albums'))->assertOk();
        $this->assertSame(3, $account->deviceSessions()->whereNull('revoked_at')->count());
    }

    public function test_a_device_of_the_same_account_goes_to_the_cabinet_without_using_the_link(): void
    {
        $device = $this->signIn();
        $account = $this->accountOf($device);
        $account->forceFill(['email' => 'jonas@example.com'])->save();
        $link = $this->link($account);

        $this->asDevice($device)->get(route('login.show', ['token' => $link]))->assertRedirect(route('app.albums'));
        $this->asDevice($device)->post(route('login.activate', ['token' => $link]))->assertRedirect(route('app.albums'));

        $this->assertNull(LoginToken::query()->sole()->used_at);
    }

    public function test_a_browser_of_another_account_switches_and_its_old_session_is_revoked(): void
    {
        $other = $this->signIn();
        $link = $this->link($this->accountWithEmail());

        $response = $this->asDevice($other)->post(route('login.activate', ['token' => $link]));

        $response->assertRedirect(route('app.albums'));
        $this->assertNull(DeviceSession::findActiveByToken($other));
        $this->asDevice($this->deviceTokenFrom($response))->get(route('app.albums'))->assertOk();
    }

    public function test_a_device_connected_by_letter_is_listed_with_local_time_and_can_be_revoked(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $first = $this->signIn();
        $account = $this->accountOf($first);
        $account->forceFill(['email' => 'jonas@example.com'])->save();

        $response = $this->asNewBrowser()
            ->withHeader('User-Agent', 'Laptopas')
            ->post(route('login.activate', ['token' => $this->link($account)]));
        $laptop = DeviceSession::findActiveByToken($this->deviceTokenFrom($response));
        $this->assertNotNull($laptop);

        $this->asDevice($first)
            ->get(route('app.devices'))
            ->assertSee('Laptopas')
            ->assertSee(__('ftdsk.devices.last_seen', ['when' => '2026-12-01 12:00']));

        $this->asDevice($first)->post(route('app.devices.revoke', ['device' => $laptop->id]));

        $this->asDevice($this->deviceTokenFrom($response))->get(route('app.albums'))->assertUnauthorized();
        Carbon::setTestNow();
    }

    public function test_an_in_app_browser_gets_a_hint_and_cannot_connect(): void
    {
        $link = $this->link($this->accountWithEmail());
        $instagram = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Instagram 350.0.0.0';

        $this->asNewBrowser()
            ->withHeader('User-Agent', $instagram)
            ->get(route('login.show', ['token' => $link]))
            ->assertSee(__('ftdsk.invite.in_app.title'))
            ->assertDontSee(__('ftdsk.login.confirm.button'));

        $this->asNewBrowser()
            ->withHeader('User-Agent', $instagram)
            ->post(route('login.activate', ['token' => $link]))
            ->assertForbidden();

        $this->assertNull(LoginToken::query()->sole()->used_at);
    }

    private function accountWithEmail(): Account
    {
        $account = $this->accountOf($this->signIn());
        $account->forceFill(['email' => 'jonas@example.com'])->save();

        return $account;
    }

    private function link(Account $account, ?Carbon $expiresAt = null): string
    {
        $token = SecretToken::generate();

        LoginToken::query()->create([
            'account_id' => $account->id,
            'token_hash' => SecretToken::hash($token),
            'expires_at' => $expiresAt ?? Carbon::now()->addMinutes(30),
        ]);

        return $token;
    }

    private function replacesText(): string
    {
        return Str::before(__('ftdsk.login.confirm.replaces'), ':max');
    }
}
