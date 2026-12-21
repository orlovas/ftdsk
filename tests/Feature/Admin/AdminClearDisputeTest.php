<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * D-495: owner su šviežiu TOTP kodu nuima ginčo žymą (`accounts.payment_disputed_at`), įrašo `action_log` ir perspėja.
 */
class AdminClearDisputeTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;

    private FakeAlertChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
    }

    public function test_owner_clears_dispute_mark_logs_and_alerts_without_personal_data(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['payment_disputed_at' => Carbon::parse('2027-04-01 10:00:00', 'UTC')])->save();
        $admin = $this->signInAs(AdminRole::Owner);

        $this->get('/admin/accounts/'.$account->id)
            ->assertOk()
            ->assertSee(route('admin.accounts.dispute.clear', ['id' => $account->id]), false);

        $this->post(route('admin.accounts.dispute.clear', ['id' => $account->id]), ['code' => $this->code()])
            ->assertRedirect('/admin/accounts/'.$account->id)
            ->assertSessionHas('admin_dispute_cleared');

        $this->assertNull($account->fresh()->payment_disputed_at);

        $entry = ActionLogEntry::query()->where('action', LoggedAction::DisputeCleared->value)->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame($account->id, $entry->target_id);
        $this->assertSame([], $entry->meta ?? []);
        $this->assertSame('ftdsk admin: clear_dispute by admin '.$admin->id.', account '.$account->id.'.', $this->channel->messages[count($this->channel->messages) - 1]);

        $this->get('/admin/accounts/'.$account->id)
            ->assertOk()
            ->assertDontSee(route('admin.accounts.dispute.clear', ['id' => $account->id]), false);
    }

    public function test_clearing_an_account_without_a_dispute_mark_does_not_log_or_alert(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Owner);
        $before = count($this->channel->messages);

        $this->post(route('admin.accounts.dispute.clear', ['id' => $account->id]), ['code' => $this->code()])
            ->assertRedirect('/admin/accounts/'.$account->id)
            ->assertSessionHasErrors('dispute');

        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::DisputeCleared->value)->count());
        $this->assertCount($before, $this->channel->messages);
    }

    public function test_support_cannot_clear_a_dispute_mark(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['payment_disputed_at' => Carbon::parse('2027-04-01 10:00:00', 'UTC')])->save();
        $this->signInAs(AdminRole::Support);

        $this->get('/admin/accounts/'.$account->id)
            ->assertOk()
            ->assertDontSee(route('admin.accounts.dispute.clear', ['id' => $account->id]), false);

        $this->post(route('admin.accounts.dispute.clear', ['id' => $account->id]), ['code' => $this->code()])
            ->assertForbidden();

        $this->assertNotNull($account->fresh()->payment_disputed_at);
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::DisputeCleared->value)->count());
    }

    public function test_wrong_step_up_code_does_not_clear_the_dispute_mark(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['payment_disputed_at' => Carbon::parse('2027-04-01 10:00:00', 'UTC')])->save();
        $this->signInAs(AdminRole::Owner);

        $this->from('/admin/accounts/'.$account->id)
            ->post(route('admin.accounts.dispute.clear', ['id' => $account->id]), ['code' => '000000'])
            ->assertRedirect('/admin/accounts/'.$account->id)
            ->assertSessionHasErrors('code');

        $this->assertNotNull($account->fresh()->payment_disputed_at);
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::DisputeCleared->value)->count());
    }

    private function signInAs(AdminRole $role): Admin
    {
        $admin = Admin::findByEmail(self::ADMIN_EMAIL) ?? $this->createAdmin(self::ADMIN_EMAIL);
        $admin->role = $role;
        $admin->save();
        $this->loginAsAdmin(self::ADMIN_EMAIL)->assertRedirect('/admin');
        $this->travel(30)->seconds();

        return $admin;
    }

    private function code(): string
    {
        $code = TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp());
        $this->travel(30)->seconds();

        return $code;
    }
}
