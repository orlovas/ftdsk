<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\DeviceSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_the_link_does_not_use_a_device_slot(): void
    {
        $issued = $this->issueInvite();

        $this->get(route('invite.show', ['token' => $issued['token']]))
            ->assertOk()
            ->assertSeeInOrder(['href="'.route('legal.terms').'"', 'href="'.route('legal.privacy').'"', '<button'], false)
            ->assertSeeText('paslaugos sąlygomis ir privatumo politika')
            ->assertDontSeeText('beta sąlygomis')
            ->assertSee(__('ftdsk.invite.button'));

        $this->assertSame(0, DeviceSession::query()->count());
        $this->assertSame(0, Account::query()->count());
        $this->assertSame(0, $issued['invite']->devicesInUse());
    }

    public function test_pressing_the_button_connects_the_device_and_opens_the_cabinet(): void
    {
        $issued = $this->issueInvite();

        $deviceToken = $this->activateInvite($issued['token']);

        $this->assertSame(1, Account::query()->count());
        $this->assertSame(1, $issued['invite']->devicesInUse());

        $this->asDevice($deviceToken)
            ->get(route('app.albums'))
            ->assertOk()
            ->assertSee(__('ftdsk.albums.empty'));
    }

    public function test_the_device_token_is_stored_only_as_a_hash(): void
    {
        $issued = $this->issueInvite();

        $deviceToken = $this->activateInvite($issued['token']);

        $this->assertDatabaseMissing('device_sessions', ['token_hash' => $deviceToken]);
        $this->assertDatabaseMissing('invites', ['token_hash' => $issued['token']]);
    }

    public function test_three_devices_connect_and_the_fourth_is_refused(): void
    {
        $issued = $this->issueInvite();

        $this->activateInvite($issued['token']);
        $this->activateInvite($issued['token']);
        $this->activateInvite($issued['token']);

        $this->assertSame(1, Account::query()->count(), 'All devices must share one account.');

        $this->asNewBrowser()
            ->post(route('invite.activate', ['token' => $issued['token']]))
            ->assertStatus(410)
            ->assertSee(__('ftdsk.invite.unusable.exhausted'));

        $this->asNewBrowser()
            ->get(route('invite.show', ['token' => $issued['token']]))
            ->assertStatus(410)
            ->assertSee(__('ftdsk.invite.unusable.exhausted'));

        $this->assertSame(3, DeviceSession::query()->count());
    }

    public function test_revoking_a_device_frees_its_slot(): void
    {
        $issued = $this->issueInvite();

        $this->activateInvite($issued['token']);
        $this->activateInvite($issued['token']);
        $this->activateInvite($issued['token']);

        DeviceSession::query()->firstOrFail()->revoke();

        $this->activateInvite($issued['token']);

        $this->assertSame(3, $issued['invite']->devicesInUse());
    }

    public function test_an_expired_link_cannot_be_activated(): void
    {
        $issued = $this->issueInvite();
        $issued['invite']->update(['expires_at' => Carbon::now()->subMinute()]);

        $this->get(route('invite.show', ['token' => $issued['token']]))
            ->assertStatus(410)
            ->assertSee(__('ftdsk.invite.unusable.expired'));

        $this->asNewBrowser()
            ->post(route('invite.activate', ['token' => $issued['token']]))
            ->assertStatus(410);

        $this->assertSame(0, DeviceSession::query()->count());
    }

    public function test_an_email_alone_does_not_stop_the_link(): void
    {
        $issued = $this->issueInvite();
        $this->accountOf($this->activateInvite($issued['token']))->forceFill(['email' => 'jonas@example.com'])->save();

        $this->activateInvite($issued['token']);

        $this->assertSame(2, $issued['invite']->devicesInUse());
    }

    public function test_the_link_stops_working_after_the_first_sign_in_by_email(): void
    {
        $issued = $this->issueInvite();
        $account = $this->accountOf($this->activateInvite($issued['token']));
        $account->forceFill(['email' => 'jonas@example.com'])->save();
        $byLetter = DeviceSession::open($account, null, 'Laptopas');

        $this->asNewBrowser()
            ->get(route('invite.show', ['token' => $issued['token']]))
            ->assertStatus(410)
            ->assertSee(__('ftdsk.invite.unusable.email_login'))
            ->assertSee(route('login'));

        $this->asNewBrowser()
            ->post(route('invite.activate', ['token' => $issued['token']]))
            ->assertStatus(410);

        $this->asDevice($byLetter)
            ->get(route('invite.show', ['token' => $issued['token']]))
            ->assertRedirect(route('app.albums'));

        $this->assertSame(2, DeviceSession::query()->count());
    }

    public function test_a_browser_of_another_account_switches_and_its_old_session_is_revoked(): void
    {
        $other = $this->signIn();

        $response = $this->asDevice($other)->post(route('invite.activate', ['token' => $this->issueInvite()['token']]));

        $response->assertRedirect(route('app.albums'));
        $this->assertNull(DeviceSession::findActiveByToken($other));
        $this->asDevice($this->deviceTokenFrom($response))->get(route('app.albums'))->assertOk();
    }

    public function test_an_unknown_link_is_not_found(): void
    {
        $this->get(route('invite.show', ['token' => 'no-such-token']))
            ->assertNotFound()
            ->assertSee(__('ftdsk.invite.unusable.not_found'));

        $this->asNewBrowser()
            ->post(route('invite.activate', ['token' => 'no-such-token']))
            ->assertNotFound();
    }

    public function test_an_in_app_browser_gets_a_hint_and_cannot_activate(): void
    {
        $issued = $this->issueInvite();
        $instagram = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Instagram 350.0.0.0';

        $this->asNewBrowser()
            ->withHeader('User-Agent', $instagram)
            ->get(route('invite.show', ['token' => $issued['token']]))
            ->assertOk()
            ->assertSee(__('ftdsk.invite.in_app.title'))
            ->assertDontSee(__('ftdsk.invite.button'));

        $this->asNewBrowser()
            ->withHeader('User-Agent', $instagram)
            ->post(route('invite.activate', ['token' => $issued['token']]))
            ->assertForbidden();

        $this->assertSame(0, DeviceSession::query()->count());
    }

    public function test_reopening_the_link_on_a_connected_device_goes_to_the_cabinet(): void
    {
        $issued = $this->issueInvite();

        $deviceToken = $this->activateInvite($issued['token']);

        $this->asDevice($deviceToken)
            ->get(route('invite.show', ['token' => $issued['token']]))
            ->assertRedirect(route('app.albums'));

        $this->asDevice($deviceToken)
            ->post(route('invite.activate', ['token' => $issued['token']]))
            ->assertRedirect(route('app.albums'));

        $this->assertSame(1, DeviceSession::query()->count());
    }
}
