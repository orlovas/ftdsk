<?php

namespace Tests\Feature;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\ApiToken;
use App\Models\DeviceSession;
use App\Services\ApiTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\CreatesAdmins;
use Tests\TestCase;

class RevokeSessionsCommandTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_without_arguments_or_with_both_or_unknown_account_it_does_nothing(): void
    {
        $device = $this->activateInvite($this->issueInvite(Plan::Free, 'jonas')['token']);
        $account = $this->accountOf($device);
        $issuedToken = app(ApiTokens::class)->issue($account, 'Lightroom');

        $this->artisan('ftdsk:revoke-sessions')
            ->expectsOutputToContain('specify an account')
            ->assertFailed();

        $this->artisan('ftdsk:revoke-sessions', ['account' => '   '])
            ->expectsOutputToContain('specify an account')
            ->assertFailed();

        $this->artisan('ftdsk:revoke-sessions', ['account' => $account->id, '--all' => true])
            ->expectsOutputToContain('cannot specify both')
            ->assertFailed();

        $this->artisan('ftdsk:revoke-sessions', ['account' => 'missing-account'])
            ->expectsOutputToContain('account not found')
            ->assertFailed();

        $this->assertSame(1, DeviceSession::query()->whereNull('revoked_at')->count());
        $this->assertNull($issuedToken['token']->fresh()?->revoked_at);
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::SessionsRevoked->value)->count());
    }

    public function test_it_revokes_one_account_by_id_email_or_slug_and_logs_without_secrets(): void
    {
        $oldRevokedAt = Carbon::parse('2026-11-01 10:00:00');
        $this->travelTo(Carbon::parse('2026-12-22 12:00:00'));

        $targetDevice = $this->activateInvite($this->issueInvite(Plan::Free, 'jonas')['token']);
        $target = $this->accountOf($targetDevice);
        $target->forceFill(['email' => 'jonas@example.lt'])->save();
        $targetToken = app(ApiTokens::class)->issue($target, 'Desktop');
        $targetDeviceHash = (string) DeviceSession::findActiveByToken($targetDevice)?->token_hash;

        $alreadyRevokedDevice = DeviceSession::query()->create([
            'account_id' => $target->id,
            'token_hash' => hash('sha256', 'old-device'),
            'last_seen_at' => $oldRevokedAt,
        ]);
        $alreadyRevokedDevice->forceFill(['revoked_at' => $oldRevokedAt])->save();

        $alreadyRevokedToken = ApiToken::query()->create([
            'account_id' => $target->id,
            'name' => 'Old token',
            'token_hash' => hash('sha256', 'old-token'),
        ]);
        $alreadyRevokedToken->forceFill(['revoked_at' => $oldRevokedAt])->save();

        $otherDevice = $this->activateInvite($this->issueInvite(Plan::Free, 'ona')['token']);
        $other = $this->accountOf($otherDevice);
        $other->forceFill(['email' => 'ona@example.lt'])->save();
        $otherToken = app(ApiTokens::class)->issue($other, 'Laptop');

        $this->asDevice($targetDevice)->get(route('app.albums'))->assertOk();
        $this->withToken($targetToken['secret'])->getJson(route('api.v1.me'))->assertOk();

        // Lookup by mixed-case email with whitespace; no warning for accounts with email.
        $this->artisan('ftdsk:revoke-sessions', ['account' => '  JONAS@Example.LT  '])
            ->doesntExpectOutputToContain('has no email')
            ->expectsOutputToContain('revoked 1 device session(s) and 1 API token(s) for account '.$target->id)
            ->assertSuccessful();

        $this->asDevice($targetDevice)->get(route('app.albums'))->assertUnauthorized();
        $this->withToken($targetToken['secret'])->getJson(route('api.v1.me'))->assertUnauthorized();

        // Repeating on already-revoked account logs nothing additional.
        $this->artisan('ftdsk:revoke-sessions', ['account' => 'JONAS'])
            ->expectsOutputToContain('revoked 0 device session(s) and 0 API token(s) for account '.$target->id)
            ->assertSuccessful();

        // Lookup by uppercase ID works while sessions are active.
        $this->artisan('ftdsk:revoke-sessions', ['account' => strtoupper($other->id)])
            ->doesntExpectOutputToContain('has no email')
            ->expectsOutputToContain('revoked 1 device session(s) and 1 API token(s) for account '.$other->id)
            ->assertSuccessful();

        $this->asDevice($otherDevice)->get(route('app.albums'))->assertUnauthorized();
        $this->withToken($otherToken['secret'])->getJson(route('api.v1.me'))->assertUnauthorized();

        // Previously revoked timestamps remain untouched.
        $this->assertTrue($alreadyRevokedDevice->fresh()?->revoked_at?->equalTo($oldRevokedAt));
        $this->assertTrue($alreadyRevokedToken->fresh()?->revoked_at?->equalTo($oldRevokedAt));

        $entries = ActionLogEntry::query()->where('action', LoggedAction::SessionsRevoked->value)->orderBy('id')->get();
        $this->assertCount(2, $entries);
        $this->assertSame([$target->id, $other->id], $entries->pluck('target_id')->all());

        foreach ($entries as $entry) {
            $this->assertSame(ActorType::Cli, $entry->actor_type);
            $this->assertNull($entry->actor_id);
            $this->assertSame('account', $entry->target_type);
            $this->assertNull($entry->meta);
            $this->assertNull($entry->ip);
            $this->assertNull($entry->user_agent);
        }

        $rawLog = json_encode(DB::table('action_log')->get(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('jonas@example.lt', $rawLog);
        $this->assertStringNotContainsString('jonas', $rawLog);
        $this->assertStringNotContainsString($targetToken['secret'], $rawLog);
        $this->assertStringNotContainsString($targetToken['token']->token_hash, $rawLog);
        $this->assertStringNotContainsString($targetDevice, $rawLog);
        $this->assertStringNotContainsString($targetDeviceHash, $rawLog);
    }

    public function test_it_warns_before_revoking_a_single_account_without_email_or_with_whitespace_email(): void
    {
        $device = $this->activateInvite($this->issueInvite(Plan::Free, 'noemail')['token']);
        $account = $this->accountOf($device);
        $account->forceFill(['email' => '   '])->save();
        app(ApiTokens::class)->issue($account, 'Plugin');

        $this->artisan('ftdsk:revoke-sessions', ['account' => $account->slug])
            ->expectsOutputToContain('has no email and will not be able to sign back in on its own')
            ->expectsOutputToContain('revoked 1 device session(s) and 1 API token(s) for account '.$account->id)
            ->assertSuccessful();

        $this->assertSame(0, $account->deviceSessions()->whereNull('revoked_at')->count());
        $this->assertSame(0, $account->apiTokens()->whereNull('revoked_at')->count());
        $this->assertSame(1, ActionLogEntry::query()->where('action', LoggedAction::SessionsRevoked->value)->count());
    }

    public function test_all_requires_confirmation_and_does_nothing_when_declined(): void
    {
        $device = $this->activateInvite($this->issueInvite(Plan::Free, 'noemail')['token']);
        $account = $this->accountOf($device);
        $token = app(ApiTokens::class)->issue($account, 'Plugin');

        $this->artisan('ftdsk:revoke-sessions', ['--all' => true])
            ->expectsOutputToContain('1 account(s) have no email and will not be able to sign back in on their own: '.$account->id.' (noemail)')
            ->expectsConfirmation('Revoke 1 active device session(s) and 1 active API token(s) for all accounts?', 'no')
            ->expectsOutputToContain('aborted, nothing revoked')
            ->assertFailed();

        $this->assertSame(1, DeviceSession::query()->whereNull('revoked_at')->count());
        $this->assertNull($token['token']->fresh()?->revoked_at);
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::SessionsRevoked->value)->count());
    }

    public function test_all_warns_about_accounts_without_email_revokes_everything_and_renders_in_admin_log(): void
    {
        $oldRevokedAt = Carbon::parse('2026-11-01 10:00:00');
        $this->travelTo(Carbon::parse('2026-12-22 12:00:00'));

        $noEmailDevice = $this->activateInvite($this->issueInvite(Plan::Free, 'be-pasto')['token']);
        $noEmail = $this->accountOf($noEmailDevice);
        $noEmail->forceFill(['email' => '   '])->save();

        // Account without email and with only an active API token (no active device session).
        $tokenOnlyNoEmail = Account::query()->create(['plan' => Plan::Free]);
        $tokenOnlySecret = app(ApiTokens::class)->issue($tokenOnlyNoEmail, 'Token Only');

        $withEmailDevice = $this->activateInvite($this->issueInvite(Plan::Free, 'su-pastu')['token']);
        $withEmail = $this->accountOf($withEmailDevice);
        $withEmail->forceFill(['email' => 'su@example.lt'])->save();
        $withEmailToken = app(ApiTokens::class)->issue($withEmail, 'Lightroom B');

        $alreadyRevoked = DeviceSession::query()->create([
            'account_id' => $withEmail->id,
            'token_hash' => hash('sha256', 'prev-revoked'),
            'last_seen_at' => $oldRevokedAt,
        ]);
        $alreadyRevoked->forceFill(['revoked_at' => $oldRevokedAt])->save();

        // Account without email and without active sessions/tokens should not appear in warning.
        $inactiveNoEmail = Account::query()->create(['plan' => Plan::Free]);

        $this->artisan('ftdsk:revoke-sessions', ['--all' => true])
            ->expectsOutputToContain('2 account(s) have no email and will not be able to sign back in on their own:')
            ->expectsOutputToContain($noEmail->id.' (be-pasto)')
            ->expectsOutputToContain($tokenOnlyNoEmail->id)
            ->doesntExpectOutputToContain($withEmail->id)
            ->doesntExpectOutputToContain($inactiveNoEmail->id)
            ->expectsConfirmation('Revoke 2 active device session(s) and 2 active API token(s) for all accounts?', 'yes')
            ->expectsOutputToContain('revoked 2 device session(s) and 2 API token(s) for all accounts')
            ->assertSuccessful();

        $this->assertSame(0, DeviceSession::query()->whereNull('revoked_at')->count());
        $this->assertSame(0, ApiToken::query()->whereNull('revoked_at')->count());
        $this->assertTrue($alreadyRevoked->fresh()?->revoked_at?->equalTo($oldRevokedAt));
        $this->asDevice($noEmailDevice)->get(route('app.albums'))->assertUnauthorized();
        $this->asDevice($withEmailDevice)->get(route('app.albums'))->assertUnauthorized();
        $this->withToken($tokenOnlySecret['secret'])->getJson(route('api.v1.me'))->assertUnauthorized();
        $this->withToken($withEmailToken['secret'])->getJson(route('api.v1.me'))->assertUnauthorized();

        $entry = ActionLogEntry::query()->where('action', LoggedAction::SessionsRevoked->value)->sole();
        $this->assertSame(ActorType::Cli, $entry->actor_type);
        $this->assertNull($entry->actor_id);
        $this->assertNull($entry->target_type);
        $this->assertNull($entry->target_id);
        $this->assertNull($entry->meta);

        // Running --all when nothing is active prints no warning and writes no second log entry.
        $this->artisan('ftdsk:revoke-sessions', ['--all' => true])
            ->doesntExpectOutputToContain('have no email')
            ->expectsConfirmation('Revoke 0 active device session(s) and 0 active API token(s) for all accounts?', 'yes')
            ->expectsOutputToContain('revoked 0 device session(s) and 0 API token(s) for all accounts')
            ->assertSuccessful();
        $this->assertSame(1, ActionLogEntry::query()->where('action', LoggedAction::SessionsRevoked->value)->count());

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/log?action=sessions_revoked')
            ->assertOk()
            ->assertSee('<td>sessions_revoked</td>', false)
            ->assertSee('<td>cli</td>', false);
    }
}
