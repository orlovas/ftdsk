<?php

namespace Tests\Feature\Billing;

use App\Enums\Plan;
use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * D-269, D-481: kas turėjo ftdsk+ pakvietimą, kainą (19,90 € / 199 €) išlaiko iki 2030-03-31. Esamiems – migracija
 * (įskaitant beta testuotojus), naujiems – aktyvuojant pakvietimą.
 */
class PriceLockTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = '2026_12_19_100000_lock_price_for_invited_accounts.php';

    public function test_the_guarantee_date_is_in_config(): void
    {
        $this->assertSame('2030-03-31', config('ftdsk.billing.price_locked_until'));
    }

    public function test_the_migration_locks_the_price_of_everyone_who_activated_a_plus_invite(): void
    {
        $activated = $this->account(Plan::Plus);
        $this->invite($activated, Plan::Plus, activated: true);

        $this->runBackfill();

        $this->assertSame('2030-03-31', $activated->fresh()->price_locked_until?->toDateString());
    }

    public function test_the_migration_covers_an_account_whose_ftdsk_plus_has_already_ended(): void
    {
        $account = $this->account(Plan::Free);
        $this->invite($account, Plan::Plus, activated: true);

        $this->runBackfill();

        $this->assertSame('2030-03-31', $account->fresh()->price_locked_until?->toDateString(), 'Pakvietimas su ftdsk+ buvo – garantija lieka.');
    }

    public function test_the_migration_skips_accounts_without_such_an_invite(): void
    {
        $registered = $this->account(Plan::Free);
        $freeInvite = $this->account(Plan::Free);
        $this->invite($freeInvite, Plan::Free, activated: true);
        $notActivated = $this->account(Plan::Plus);
        $this->invite($notActivated, Plan::Plus, activated: false);

        $this->runBackfill();

        $this->assertNull($registered->fresh()->price_locked_until);
        $this->assertNull($freeInvite->fresh()->price_locked_until);
        $this->assertNull($notActivated->fresh()->price_locked_until, 'Rezervuotas, bet neaktyvuotas pakvietimas gauna garantiją aktyvuojant.');
    }

    public function test_the_migration_keeps_an_earlier_value_and_can_run_twice(): void
    {
        $account = $this->account(Plan::Plus);
        $this->invite($account, Plan::Plus, activated: true);
        $account->forceFill(['price_locked_until' => '2029-01-01'])->save();

        $this->runBackfill();
        $this->runBackfill();

        $this->assertSame('2029-01-01', $account->fresh()->price_locked_until?->toDateString());
    }

    public function test_activating_a_plus_invite_locks_the_price(): void
    {
        $issued = $this->issueInvite(Plan::Plus);

        $account = $this->accountOf($this->activateInvite($issued['token']));

        $this->assertSame('2030-03-31', $account->price_locked_until?->toDateString());
    }

    public function test_activating_a_plus_invite_with_a_reserved_address_locks_the_price(): void
    {
        $issued = $this->issueInvite(Plan::Plus, 'jonas');
        $this->assertNull(Account::query()->where('slug', 'jonas')->sole()->price_locked_until, 'Iki aktyvavimo – dar ne.');

        $account = $this->accountOf($this->activateInvite($issued['token']));

        $this->assertSame('jonas', $account->slug);
        $this->assertSame('2030-03-31', $account->price_locked_until?->toDateString());
    }

    public function test_activating_a_free_invite_does_not_lock_the_price(): void
    {
        $issued = $this->issueInvite(Plan::Free);

        $account = $this->accountOf($this->activateInvite($issued['token']));

        $this->assertNull($account->price_locked_until);
    }

    public function test_activation_does_not_move_an_earlier_guarantee(): void
    {
        $issued = $this->issueInvite(Plan::Plus, 'jonas');
        Account::query()->where('slug', 'jonas')->sole()->forceFill(['price_locked_until' => '2029-06-30'])->save();

        $account = $this->accountOf($this->activateInvite($issued['token']));

        $this->assertSame('2029-06-30', $account->price_locked_until?->toDateString());
    }

    public function test_the_guarantee_follows_the_config_value(): void
    {
        config(['ftdsk.billing.price_locked_until' => '2031-01-31']);
        $issued = $this->issueInvite(Plan::Plus);

        $account = $this->accountOf($this->activateInvite($issued['token']));

        $this->assertSame('2031-01-31', $account->price_locked_until?->toDateString());
    }

    private function runBackfill(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION);
        $migration->up();
    }

    private function account(Plan $plan): Account
    {
        $account = new Account(['plan' => $plan]);
        $account->save();

        return $account;
    }

    private function invite(Account $account, Plan $plan, bool $activated): void
    {
        $inviteId = (string) Str::ulid();
        DB::table('invites')->insert([
            'id' => $inviteId,
            'token_hash' => hash('sha256', $inviteId),
            'plan' => $plan->value,
            'account_id' => $account->id,
            'max_devices' => 3,
            'expires_at' => Carbon::now()->addDays(30),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        if ($activated) {
            DB::table('device_sessions')->insert([
                'id' => (string) Str::ulid(),
                'account_id' => $account->id,
                'invite_id' => $inviteId,
                'token_hash' => hash('sha256', 'device-'.$inviteId),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        }
    }
}
