<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\Album;
use App\Models\DeviceSession;
use App\Models\EmailChangeRequest;
use App\Models\LoginToken;
use App\Services\ActionLog;
use App\Services\RegistrationStats;
use App\Support\SecretToken;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * G3 (D-316, D-319): naktinis nepatvirtintų registracijų valymas ir kasdienis perspėjimas su skaičiais.
 */
class PruneRegistrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_old_unconfirmed_registration_is_deleted_with_its_links_and_the_address_is_freed(): void
    {
        $old = $this->registration('senas', 8);
        $this->link($old);
        $this->link($old);
        app(ActionLog::class)->record(ActorType::System, null, LoggedAction::TermsAccepted, $old, [], null);

        $this->artisan('ftdsk:prune-registrations')->expectsOutput('registered in 24 h: 0, deleted: 1, kept: 0')->assertSuccessful();

        $this->assertSame(0, Account::query()->count());
        $this->assertSame(0, LoginToken::query()->count());
        $this->assertSame(1, ActionLogEntry::query()->where('target_id', $old->id)->count(), 'The log is append-only and holds no address.');

        $reborn = new Account(['plan' => Plan::Free]);
        $reborn->slug = 'senas';
        $reborn->email = 'kitas@example.com';
        $reborn->save();
        $this->assertTrue($reborn->exists);
    }

    public function test_a_registration_that_asked_for_a_link_within_a_day_is_left_for_the_next_night(): void
    {
        $retrying = $this->registration('bando-dar-karta', 20);
        $this->link($retrying, 2);
        $gone = $this->registration('pamirsta', 20);
        $this->link($gone, 30);

        $this->artisan('ftdsk:prune-registrations')->expectsOutput('registered in 24 h: 0, deleted: 1, kept: 0')->assertSuccessful();

        $this->assertSame(['bando-dar-karta'], Account::query()->pluck('slug')->all());
        $this->assertSame(1, LoginToken::query()->count());
    }

    public function test_the_one_day_grace_does_not_apply_to_registrations_older_than_thirty_days(): void
    {
        $underCap = $this->registration('dar-ne-trisdesimt', 29);
        $this->link($underCap, 2);
        $overCap = $this->registration('per-senas', 31);
        $this->link($overCap, 2);

        $this->artisan('ftdsk:prune-registrations')->expectsOutput('registered in 24 h: 0, deleted: 1, kept: 0')->assertSuccessful();

        $this->assertSame(['dar-ne-trisdesimt'], Account::query()->pluck('slug')->all());
        $this->assertSame(1, LoginToken::query()->count());
    }

    public function test_the_seven_day_boundary_is_exclusive(): void
    {
        $this->registration('beveik-sena', 6.9);
        $this->registration('sena', 7.1);

        $this->artisan('ftdsk:prune-registrations')->assertSuccessful();

        $this->assertSame(['beveik-sena'], Account::query()->pluck('slug')->all());
    }

    public function test_only_the_registrations_that_never_opened_are_deleted(): void
    {
        $this->registration('jaunas', 6);
        $withDevice = $this->registration('turi-irengini', 30);
        DeviceSession::open($withDevice, null, 'test');
        $revoked = $this->registration('atsauktas', 30);
        DeviceSession::findActiveByToken(DeviceSession::open($revoked, null, 'test'))?->revoke();
        $confirmed = $this->registration('patvirtintas', 30);
        $confirmed->email_verified_at = Carbon::now()->subDays(29);
        $confirmed->save();
        $invited = $this->accountOf($this->signIn());
        $invited->forceFill(['created_at' => Carbon::now()->subDays(60)])->save();
        $stale = $this->registration('nepatvirtintas', 7.5);

        $this->artisan('ftdsk:prune-registrations')->assertSuccessful();

        $this->assertEqualsCanonicalizing(
            ['jaunas', 'turi-irengini', 'atsauktas', 'patvirtintas', $invited->slug],
            Account::query()->pluck('slug')->all(),
        );
        $this->assertNull(Account::query()->find($stale->id));
    }

    public function test_a_registration_with_an_album_or_an_email_change_is_kept_and_counted(): void
    {
        $withAlbum = $this->registration('su-albumu', 9);
        $album = new Album;
        $album->account_id = $withAlbum->id;
        $album->slug = 'albumas';
        $album->title = 'Albumas';
        $album->save();

        $withChange = $this->registration('su-prasymu', 9);
        $change = new EmailChangeRequest;
        $change->account_id = $withChange->id;
        $change->token_hash = SecretToken::hash('x');
        $change->new_email = 'naujas@example.com';
        $change->expires_at = Carbon::now()->addDay();
        $change->save();

        $this->registration('be-nieko', 9);

        $this->artisan('ftdsk:prune-registrations')->expectsOutput('registered in 24 h: 0, deleted: 1, kept: 2')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['su-albumu', 'su-prasymu'], Account::query()->pluck('slug')->all());
        $this->assertSame(['ftdsk: registrations in 24 h 0, unconfirmed removed 1, unconfirmed kept because they own data 2.'], $this->alerts()->messages);
    }

    public function test_the_alert_has_only_numbers_and_is_quiet_when_there_is_nothing_to_report(): void
    {
        $this->artisan('ftdsk:prune-registrations')->assertSuccessful();
        $this->assertSame([], $this->alerts()->messages);

        $this->registration('naujas-1', 0.2);
        $this->registration('naujas-2', 0.5);
        $this->registration('senas', 10);

        $this->artisan('ftdsk:prune-registrations')->assertSuccessful();

        $this->assertSame(['ftdsk: registrations in 24 h 2, unconfirmed removed 1.'], $this->alerts()->messages);
    }

    public function test_an_unsent_alert_does_not_undo_the_cleaning(): void
    {
        $this->alerts()->down = true;
        $this->registration('senas', 10);

        $this->artisan('ftdsk:prune-registrations')->assertSuccessful();

        $this->assertSame(0, Account::query()->count());
    }

    public function test_the_counts_leave_out_invited_accounts_and_count_only_waiting_registrations_as_waiting(): void
    {
        $this->accountOf($this->signIn());
        $waiting = $this->registration('laukia', 0.1);
        $opened = $this->registration('atidare', 0.1);
        $opened->email_verified_at = Carbon::now();
        $opened->save();
        DeviceSession::open($opened, null, 'test');
        $this->registration('senas', 3);

        $stats = new RegistrationStats;

        $this->assertSame(2, $stats->lastDay());
        $this->assertSame(2, $stats->waiting());
        $this->assertTrue($waiting->awaitsVerification());
    }

    public function test_the_scheduler_runs_it_nightly(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'ftdsk:prune-registrations'));

        $this->assertNotNull($event);
        $this->assertSame('20 3 * * *', $event->expression);
    }

    private function registration(string $slug, float $daysOld): Account
    {
        $account = new Account(['plan' => Plan::Free]);
        $account->slug = $slug;
        $account->email = $slug.'@example.com';
        $account->created_at = Carbon::now()->subMinutes((int) ($daysOld * 24 * 60));
        $account->save();

        return $account;
    }

    private function link(Account $account, float $hoursOld = 48): void
    {
        $token = LoginToken::query()->create([
            'account_id' => $account->id,
            'token_hash' => SecretToken::hash(SecretToken::generate()),
            'expires_at' => Carbon::now()->addMinutes(30),
        ]);
        $token->created_at = Carbon::now()->subMinutes((int) ($hoursOld * 60));
        $token->save();
    }

    private function alerts(): FakeAlertChannel
    {
        $channel = $this->app->make(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel;
    }
}
