<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\AdminRole;
use App\Enums\ExportReason;
use App\Enums\LoggedAction;
use App\Models\Account;
use App\Models\AccountExport;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Services\AccountExports;
use App\Support\DisplayTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * D-452: owner su šviežiu TOTP kodu pradeda visų albumų eksportą (uždarymas, nutraukimas), įrašo `action_log` ir perspėja.
 */
class AdminRequestExportTest extends TestCase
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

    public function test_the_owner_starts_an_export_and_it_is_logged_without_personal_data(): void
    {
        $account = $this->account('jonas');
        $admin = $this->signInAs(AdminRole::Owner);

        $this->get('/admin/accounts/'.$account->id)->assertOk()
            ->assertSee(route('admin.accounts.export', ['id' => $account->id]), false)
            ->assertSee('value="closure"', false)
            ->assertSee('value="termination"', false)
            ->assertDontSee('value="regular"', false);

        $this->start($account, 'closure')->assertRedirect('/admin/accounts/'.$account->id)->assertSessionHas('admin_export_requested');

        $export = AccountExport::query()->sole();
        $this->assertSame([$account->id, ExportReason::Closure], [$export->account_id, $export->reason]);

        $entry = ActionLogEntry::query()->where('action', LoggedAction::ExportRequested->value)->sole();
        $this->assertSame([$admin->id, $account->id, []], [$entry->actor_id, $entry->target_id, $entry->meta ?? []]);
        $this->assertSame('ftdsk admin: request_export by admin '.$admin->id.', account '.$account->id.'.', $this->channel->messages[count($this->channel->messages) - 1]);

        $this->get('/admin/accounts/'.$account->id)->assertOk()->assertSee(__('admin.export.last_pending', [
            'reason' => __('admin.export.reason.closure'), 'requested' => DisplayTime::format($export->requested_at),
        ]));
    }

    public function test_the_thirty_day_limit_of_the_photographer_does_not_stop_the_owner(): void
    {
        $account = $this->account('jonas');
        app(AccountExports::class)->request($account, ExportReason::Regular)->forceFill(['ready_at' => now()])->save();
        $this->signInAs(AdminRole::Owner);

        $this->start($account, 'termination')->assertSessionHasNoErrors();

        $this->assertSame(1, AccountExport::query()->where('reason', 'termination')->count());
    }

    public function test_a_pending_export_is_not_started_twice(): void
    {
        $account = $this->account('jonas');
        app(AccountExports::class)->request($account, ExportReason::Closure);
        $this->signInAs(AdminRole::Owner);
        $alerts = count($this->channel->messages);

        $this->start($account, 'closure')->assertSessionHasErrors(['export' => __('admin.export.pending')]);

        $this->assertNothingStarted($alerts, 1);
    }

    public function test_an_account_whose_albums_cannot_be_published_is_refused_instead_of_waiting_forever(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Owner);
        $alerts = count($this->channel->messages);

        foreach ([['email' => null], ['email' => 'jonas@example.test', 'slug' => null]] as $missing) {
            $account->forceFill($missing)->save();
            $this->start($account, 'closure')->assertSessionHasErrors(['export' => __('admin.export.needs_email')]);
        }

        $this->assertNothingStarted($alerts);
    }

    public function test_the_owner_cannot_start_a_regular_or_an_unknown_one(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Owner);
        $alerts = count($this->channel->messages);

        foreach (['regular', 'kita', ''] as $reason) {
            $this->start($account, $reason)->assertSessionHasErrors(['reason' => __('admin.export.bad_reason')]);
        }

        $this->assertNothingStarted($alerts);
    }

    public function test_support_and_a_wrong_code_start_nothing(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Support);
        $this->get('/admin/accounts/'.$account->id)->assertOk()->assertDontSee(route('admin.accounts.export', ['id' => $account->id]), false);
        $this->start($account, 'closure')->assertForbidden();

        $this->signInAs(AdminRole::Owner);
        $this->from('/admin/accounts/'.$account->id)
            ->post(route('admin.accounts.export', ['id' => $account->id]), ['reason' => 'closure', 'code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertSame(0, AccountExport::query()->count());
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::ExportRequested->value)->count());
    }

    /**
     * @return TestResponse<Response>
     */
    private function start(Account $account, string $reason): TestResponse
    {
        return $this->post(route('admin.accounts.export', ['id' => $account->id]), ['reason' => $reason, 'code' => $this->code()]);
    }

    private function assertNothingStarted(int $alerts, int $existing = 0): void
    {
        $this->assertSame($existing, AccountExport::query()->count());
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::ExportRequested->value)->count());
        $this->assertCount($alerts, $this->channel->messages);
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
