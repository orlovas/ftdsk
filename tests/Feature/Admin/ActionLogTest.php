<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Services\ActionLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use LogicException;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * W1a: žurnalas action_log ir prisijungimo perspėjimai (D-205, D-206, WP-10).
 */
class ActionLogTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    private FakeAlertChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
        // Laikas žingsnio viduryje: kiekvienas prisijungimas teste naudoja dabartinį TOTP žingsnį.
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
    }

    public function test_a_login_is_logged_with_the_admin_and_alerted_without_the_email(): void
    {
        $admin = $this->createAdmin();

        $this->withHeader('User-Agent', 'TestBrowser/1.0')->loginAsAdmin()->assertRedirect('/admin');

        $entry = ActionLogEntry::query()->sole();
        $this->assertSame(ActorType::Admin, $entry->actor_type);
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame('login', $entry->action);
        $this->assertNull($entry->target_type);
        $this->assertNull($entry->meta);
        $this->assertSame('10.9.9.9', $entry->ip);
        $this->assertSame('TestBrowser/1.0', $entry->user_agent);

        $this->assertSame(['ftdsk admin: login, admin '.$admin->id.'.'], $this->channel->messages);
    }

    public function test_a_failed_login_names_the_claimed_admin_by_id_only(): void
    {
        $admin = $this->createAdmin();

        $this->failLogin(self::ADMIN_EMAIL, '10.0.1.1');
        $this->failLogin('nobody@example.lt', '10.0.1.2');

        $entries = ActionLogEntry::query()->orderBy('id')->get();
        $this->assertSame(['login_failed', 'login_failed'], $entries->pluck('action')->all());
        $this->assertSame([null, null], $entries->pluck('actor_id')->all());
        $this->assertSame(['admin', null], $entries->pluck('target_type')->all());
        $this->assertSame([$admin->id, null], $entries->pluck('target_id')->all());
        $this->assertNoSecretsInTheLog();
    }

    public function test_the_failure_that_locks_the_email_is_marked(): void
    {
        config(['ftdsk.admin.lockout_after_failures' => 2]);
        $this->createAdmin();

        $this->failLogin(self::ADMIN_EMAIL, '10.0.2.1');
        $this->failLogin(self::ADMIN_EMAIL, '10.0.2.2');

        $this->assertSame([null, ['locked' => true]], ActionLogEntry::query()->orderBy('id')->pluck('meta')->all());
    }

    public function test_attempts_refused_by_the_limits_are_not_logged(): void
    {
        $this->createAdmin();

        foreach (range(1, 7) as $i) {
            $this->failLogin(self::ADMIN_EMAIL, '10.0.3.1');
        }

        // Riba 5 per minutę iš vieno IP: likę du atmesti netikrinant slaptažodžio.
        $this->assertSame(5, ActionLogEntry::query()->count());
    }

    public function test_failures_are_alerted_once_per_series_with_a_reminder_while_they_go_on(): void
    {
        $this->createAdmin();

        foreach (range(1, 3) as $i) {
            $this->failLogin(self::ADMIN_EMAIL, "10.0.4.$i");
        }
        $this->assertCount(1, $this->channel->messages);
        $this->assertStringStartsWith('ftdsk admin ALERT: failed admin login attempt.', $this->channel->messages[0]);

        // Serija tęsiasi (tarpai trumpesni nei 30 min tylos), po 60 min – priminimas su skaičiumi.
        foreach (range(1, 3) as $i) {
            $this->travel(25)->minutes();
            $this->failLogin(self::ADMIN_EMAIL, "10.0.5.$i");
        }
        $this->assertCount(2, $this->channel->messages);
        $this->assertStringContainsString('ftdsk admin REMINDER: 6 failed admin login attempt(s) since', $this->channel->messages[1]);

        // Po 30 min tylos – nauja serija ir nauja žinutė.
        $this->travel(31)->minutes();
        $this->failLogin(self::ADMIN_EMAIL, '10.0.6.1');
        $this->assertCount(3, $this->channel->messages);
        $this->assertStringStartsWith('ftdsk admin ALERT:', $this->channel->messages[2]);

        foreach ($this->channel->messages as $message) {
            $this->assertStringNotContainsString(self::ADMIN_EMAIL, $message);
            $this->assertStringNotContainsString('10.0.', $message);
        }
    }

    public function test_an_alert_that_cannot_be_sent_does_not_block_the_login_and_is_retried_by_the_next_failure(): void
    {
        $this->createAdmin();
        $this->channel->down = true;
        Log::spy();

        $this->failLogin(self::ADMIN_EMAIL, '10.0.7.1');
        $this->loginAsAdmin()->assertRedirect('/admin');
        $this->assertAuthenticated('admin');
        Log::shouldHaveReceived('error')->with('Admin login alert not delivered.', \Mockery::any())->twice();

        $this->channel->down = false;
        $this->post('/admin/logout');
        $this->app['auth']->forgetGuards();
        $this->failLogin(self::ADMIN_EMAIL, '10.0.7.2');

        $this->assertCount(1, $this->channel->messages);
        $this->assertSame(['login_failed', 'login', 'logout', 'login_failed'], ActionLogEntry::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_logout_is_logged(): void
    {
        $admin = $this->createAdmin();
        $this->loginAsAdmin();

        $this->post('/admin/logout')->assertRedirect('/admin/login');

        $entry = ActionLogEntry::query()->where('action', 'logout')->sole();
        $this->assertSame($admin->id, $entry->actor_id);
    }

    public function test_admin_commands_are_logged_as_cli_with_the_admin_as_target(): void
    {
        $this->artisan('ftdsk:admin-create', ['email' => 'help@example.lt', '--role' => 'support'])
            ->expectsQuestion('password', self::ADMIN_PASSWORD)
            ->expectsQuestion('password again', self::ADMIN_PASSWORD)
            ->assertSuccessful();
        $this->artisan('ftdsk:admin-reset-totp', ['email' => 'help@example.lt'])->assertSuccessful();
        $this->artisan('ftdsk:admin-disable', ['email' => 'help@example.lt'])->assertSuccessful();

        $admin = Admin::query()->sole();
        $entries = ActionLogEntry::query()->orderBy('id')->get();

        $this->assertSame(['admin_created', 'admin_totp_reset', 'admin_disabled'], $entries->pluck('action')->all());
        foreach ($entries as $entry) {
            $this->assertSame(ActorType::Cli, $entry->actor_type);
            $this->assertNull($entry->actor_id);
            $this->assertSame('admin', $entry->target_type);
            $this->assertSame($admin->id, $entry->target_id);
            $this->assertNull($entry->ip);
        }
        $this->assertSame(['role' => 'support'], $entries[0]->meta);
        $this->assertNoSecretsInTheLog('help@example.lt');
    }

    public function test_meta_takes_only_ids_and_parameters(): void
    {
        $log = app(ActionLog::class);

        $entry = $log->cli(LoggedAction::AdminCreated, null, ['plan' => 'plus', 'days' => 30, 'album' => '01JZ0000000000000000000000', 'locked' => true]);
        $this->assertSame(['plan' => 'plus', 'days' => 30, 'album' => '01JZ0000000000000000000000', 'locked' => true], $entry->refresh()->meta);

        foreach ([
            ['email' => 'x'],
            ['new_mail' => 'x'],
            ['password' => 'x'],
            ['token' => 'x'],
            ['sha256_hash' => 'x'],
            ['code' => '123456'],
            ['totp_step' => 1],
            ['title' => 'x'],
            ['original_name' => 'x'],
            ['secret' => 'x'],
            ['to' => 'owner@example.lt'],
            ['album' => 'Mūsų vestuvės'],
            ['album' => 'Wedding 2026'],
            ['value' => str_repeat('a', 65)],
            ['nested' => ['a' => 1]],
            [0 => 'x'],
        ] as $meta) {
            try {
                $log->cli(LoggedAction::AdminCreated, null, $meta);
                $this->fail('meta accepted: '.json_encode($meta));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, ActionLogEntry::query()->count());
    }

    public function test_rows_cannot_be_changed_or_deleted(): void
    {
        $entry = app(ActionLog::class)->cli(LoggedAction::AdminDisabled);

        try {
            $entry->action = 'login';
            $entry->save();
            $this->fail('the row was updated');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $entry->delete();
            $this->fail('the row was deleted');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('admin_disabled', DB::table('action_log')->value('action'));
    }

    private function failLogin(string $email, string $ip): void
    {
        $this->from('/admin/login')
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/admin/login', ['email' => $email, 'password' => 'wrong password!', 'code' => '000000'])
            ->assertSessionHasErrors('email');
    }

    private function assertNoSecretsInTheLog(string $email = self::ADMIN_EMAIL): void
    {
        $raw = json_encode(DB::table('action_log')->get(), JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString($email, $raw);
        $this->assertStringNotContainsString(hash('sha256', $email), $raw);
        $this->assertStringNotContainsString(self::ADMIN_PASSWORD, $raw);
        $this->assertStringNotContainsString('wrong password!', $raw);
        $this->assertStringNotContainsString('000000', $raw);
    }
}
