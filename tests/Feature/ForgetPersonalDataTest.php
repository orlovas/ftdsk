<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Models\Account;
use App\Models\DeviceSession;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Asmens duomenys nelaikomi ilgiau, nei žada /privatumas: atjungtų įrenginių naršyklės eilutės ir nepavykusių užduočių adresai.
 */
class ForgetPersonalDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_devices_that_are_no_longer_connected_lose_the_browser(): void
    {
        $account = $this->account('jonas', 'jonas@example.com');
        $active = $this->device($account);
        $revoked = $this->device($account);
        $revoked->revoke();
        $idle = $this->device($account, Carbon::now()->subDays((int) config('ftdsk.device.idle_days') + 1));
        // Be el. pašto paskyros įrenginys pagal laiką neatsijungia.
        $idleWithoutEmail = $this->device($this->account('ona', null), Carbon::now()->subYears(2));

        $this->artisan('ftdsk:forget-device-browsers')->expectsOutput('forgotten: 2')->assertSuccessful();
        $this->artisan('ftdsk:forget-device-browsers')->expectsOutput('forgotten: 0')->assertSuccessful();

        $this->assertSame('Firefox', $active->refresh()->user_agent);
        $this->assertSame('Firefox', $idleWithoutEmail->refresh()->user_agent);
        $this->assertNull($revoked->refresh()->user_agent);
        $this->assertNull($idle->refresh()->user_agent);
        $this->assertNotNull($revoked->last_seen_at);
    }

    public function test_the_row_stays_so_an_opened_registration_does_not_become_unconfirmed(): void
    {
        $account = $this->account('jonas', 'jonas@example.com');
        $this->assertTrue($account->awaitsVerification());
        $this->device($account)->revoke();

        $this->artisan('ftdsk:forget-device-browsers')->expectsOutput('forgotten: 1')->assertSuccessful();

        $this->assertFalse($account->refresh()->awaitsVerification());
    }

    public function test_failed_jobs_older_than_thirty_days_are_deleted(): void
    {
        $this->failedJob(Carbon::now()->subDays(31));
        $kept = $this->failedJob(Carbon::now()->subDays(29));

        $this->artisan('queue:prune-failed', ['--hours' => (int) config('ftdsk.failed_jobs.keep_days') * 24])->assertSuccessful();

        $this->assertSame([$kept], DB::table('failed_jobs')->pluck('uuid')->all());
    }

    public function test_both_run_every_night(): void
    {
        $events = collect(app(Schedule::class)->events());
        $devices = $events->sole(fn ($event): bool => str_contains((string) $event->command, 'ftdsk:forget-device-browsers'));
        $jobs = $events->sole(fn ($event): bool => str_contains((string) $event->command, 'queue:prune-failed'));

        $this->assertSame('25 3 * * *', $devices->expression);
        $this->assertSame('35 3 * * *', $jobs->expression);
        $this->assertStringContainsString('--hours=720', (string) $jobs->command);
    }

    private function account(string $slug, ?string $email): Account
    {
        $account = new Account(['plan' => Plan::Free]);
        $account->forceFill(['slug' => $slug, 'email' => $email])->save();

        return $account;
    }

    private function device(Account $account, ?Carbon $lastSeen = null): DeviceSession
    {
        $device = DeviceSession::findActiveByToken(DeviceSession::open($account, null, 'Firefox'));
        $this->assertNotNull($device);
        $device->last_seen_at = $lastSeen ?? Carbon::now();
        $device->save();

        return $device;
    }

    private function failedJob(Carbon $at): string
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid, 'connection' => 'database', 'queue' => 'mail', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $at,
        ]);

        return $uuid;
    }
}
