<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\Plan;
use App\Jobs\SendRawEraseNotice;
use App\Models\Account;
use App\Models\DeviceSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * ftdsk+ be el. pašto neįjungiamas (Q-125), o neišėjęs laiškas apie RAW ištrynimą pasiekia operatorių.
 */
class PlusNeedsEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_plus_invite_asks_for_an_email_and_saves_it(): void
    {
        $token = $this->issueInvite(Plan::Plus)['token'];

        $this->get(route('invite.show', ['token' => $token]))->assertOk()->assertSee('name="email"', false);

        $this->post(route('invite.activate', ['token' => $token]), ['email' => ' Jonas@Example.LT '])
            ->assertRedirect(route('app.albums'));

        $account = Account::query()->sole();
        $this->assertSame('jonas@example.lt', $account->email);
        $this->assertNull($account->email_verified_at);

        // Antras įrenginys: adresas jau yra, lauko nebėra.
        $this->asNewBrowser()->get(route('invite.show', ['token' => $token]))->assertOk()->assertDontSee('name="email"', false);
    }

    public function test_without_a_usable_email_a_plus_invite_changes_nothing(): void
    {
        $taken = new Account(['plan' => Plan::Free]);
        $taken->email = 'taken@example.lt';
        $taken->save();
        $token = $this->issueInvite(Plan::Plus)['token'];

        foreach (['', 'not-an-email', 'taken@example.lt'] as $email) {
            $this->post(route('invite.activate', ['token' => $token]), ['email' => $email])
                ->assertSessionHasErrors('email');
        }

        $this->assertSame(1, Account::query()->count());
        $this->assertSame(0, DeviceSession::query()->count());
    }

    public function test_a_free_invite_asks_for_nothing(): void
    {
        $token = $this->issueInvite(Plan::Free)['token'];

        $this->get(route('invite.show', ['token' => $token]))->assertOk()->assertDontSee('name="email"', false);
        $this->post(route('invite.activate', ['token' => $token]))->assertRedirect(route('app.albums'));

        $this->assertNull(Account::query()->sole()->email);
    }

    public function test_a_notice_that_failed_reaches_the_operator(): void
    {
        $channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $channel);

        (new SendRawEraseNotice('01jaccountid', 7))->failed();

        $this->assertSame(['ftdsk: the RAW erase notice (7 days left) was not sent for account 01jaccountid.'], $channel->messages);
    }
}
