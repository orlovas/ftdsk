<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\Plan;
use App\Models\Account;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * D-347: perspėjimas operatoriui, jei per 24 val. registracijų daugiau nei riba (ftdsk.register.alert_threshold, 20).
 */
class RegisterAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_default_threshold_is_twenty(): void
    {
        $this->assertSame(20, config('ftdsk.register.alert_threshold'));
    }

    public function test_twenty_registrations_are_quiet_and_twenty_one_send_one_alert_a_day(): void
    {
        $this->registrations(20);

        $this->artisan('ftdsk:register-alert')->expectsOutput('registered in 24 h: 20, threshold: 20, alert: none')->assertSuccessful();
        $this->assertSame([], $this->alerts()->messages);

        $this->registrations(1, 'kitas');

        $this->artisan('ftdsk:register-alert')->expectsOutput('registered in 24 h: 21, threshold: 20, alert: sent')->assertSuccessful();
        $this->assertSame(['ftdsk: registrations in 24 h 21 exceed the threshold 20.'], $this->alerts()->messages);

        // Tą pačią parą – tylu, net jei registracijų dar daugiau.
        $this->registrations(3, 'dar');
        $this->artisan('ftdsk:register-alert')->expectsOutput('registered in 24 h: 24, threshold: 20, alert: none')->assertSuccessful();
        $this->assertCount(1, $this->alerts()->messages);
    }

    public function test_the_next_utc_day_may_alert_again(): void
    {
        $this->registrations(21);
        $this->artisan('ftdsk:register-alert')->assertSuccessful();

        $this->travel(25)->hours();
        $this->registrations(21, 'sekanti');
        $this->artisan('ftdsk:register-alert')->assertSuccessful();

        $this->assertSame(['ftdsk: registrations in 24 h 21 exceed the threshold 20.', 'ftdsk: registrations in 24 h 21 exceed the threshold 20.'], $this->alerts()->messages);
    }

    public function test_an_alert_that_did_not_reach_the_channel_is_tried_again_the_next_run(): void
    {
        $this->registrations(21);

        $this->alerts()->down = true;
        $this->artisan('ftdsk:register-alert')->expectsOutput('registered in 24 h: 21, threshold: 20, alert: none')->assertSuccessful();
        $this->assertSame([], $this->alerts()->messages);

        $this->alerts()->down = false;
        $this->artisan('ftdsk:register-alert')->expectsOutput('registered in 24 h: 21, threshold: 20, alert: sent')->assertSuccessful();
        $this->assertCount(1, $this->alerts()->messages);
    }

    public function test_the_threshold_comes_from_config_and_old_registrations_do_not_count(): void
    {
        config(['ftdsk.register.alert_threshold' => 2]);
        $this->registrations(2);
        $this->registrations(5, 'sena', 30);

        $this->artisan('ftdsk:register-alert')->expectsOutput('registered in 24 h: 2, threshold: 2, alert: none')->assertSuccessful();
        $this->assertSame([], $this->alerts()->messages);

        $this->registrations(1, 'nauja');
        $this->artisan('ftdsk:register-alert')->assertSuccessful();
        $this->assertSame(['ftdsk: registrations in 24 h 3 exceed the threshold 2.'], $this->alerts()->messages);
    }

    public function test_invited_accounts_are_not_registrations(): void
    {
        config(['ftdsk.register.alert_threshold' => 0]);
        $this->signIn();

        $this->artisan('ftdsk:register-alert')->expectsOutput('registered in 24 h: 0, threshold: 0, alert: none')->assertSuccessful();
        $this->assertSame([], $this->alerts()->messages);
    }

    public function test_the_command_runs_every_hour(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'ftdsk:register-alert'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
    }

    // Tas pats pagalbininkas kaip PruneRegistrationsTest::registration(): ten jis privatus ir po vieną paskyrą; čia reikia pluoštų.
    private function registrations(int $count, string $prefix = 'reg', float $daysOld = 0): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $account = new Account(['plan' => Plan::Free]);
            $account->slug = $prefix.'-'.$i;
            $account->email = $prefix.$i.'@example.com';
            $account->created_at = Carbon::now()->subMinutes((int) ($daysOld * 24 * 60));
            $account->save();
        }
    }

    private function alerts(): FakeAlertChannel
    {
        $channel = $this->app->make(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel;
    }
}
