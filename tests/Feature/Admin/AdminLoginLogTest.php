<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\ActorType;
use App\Models\ActionLogEntry;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * W1a-2: prisijungimai žurnale action_log ir perspėjimai (D-205, D-206, WP-10).
 */
class AdminLoginLogTest extends TestCase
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

    public function test_alerts_are_sent_after_the_response_and_do_not_hold_the_login(): void
    {
        // Telegram gali atsakyti tik po alerts.telegram.timeout_seconds: perspėjimas siunčiamas po atsakymo (PR 7).
        $deferred = new class extends DeferredCallbackCollection
        {
            public bool $hold = true;

            public function invokeWhen(?Closure $when = null): void
            {
                if (! $this->hold) {
                    parent::invokeWhen($when);
                }
            }
        };
        $this->app->instance(DeferredCallbackCollection::class, $deferred);
        $admin = $this->createAdmin();

        $this->loginAsAdmin()->assertRedirect('/admin');
        $this->failLogin('nobody@example.lt', '10.0.1.2');

        $this->assertSame([], $this->channel->messages);
        $this->assertCount(2, $deferred);

        $deferred->hold = false;
        $deferred->invoke();

        $this->assertSame('ftdsk admin: login, admin '.$admin->id.'.', $this->channel->messages[0]);
        $this->assertStringStartsWith('ftdsk admin ALERT: 1 failed admin login attempt(s)', $this->channel->messages[1]);
    }

    public function test_a_failed_json_login_is_alerted_after_its_422_response(): void
    {
        // Atidėti veiksmai po atsakymo ≥ 400 vykdomi tik su always: true.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.3'])
            ->postJson('/admin/login', ['email' => 'nobody@example.lt', 'password' => 'wrong password!', 'code' => '000000'])
            ->assertStatus(422);

        $this->assertCount(1, $this->channel->messages);
        $this->assertStringStartsWith('ftdsk admin ALERT: 1 failed admin login attempt(s)', $this->channel->messages[0]);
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

        // Riba 5 per minutę iš vieno IP: likę du atmesti netikrinant slaptažodžio – be eilutės ir be perspėjimo.
        $this->assertSame(5, ActionLogEntry::query()->count());
        // Priminime 5 + 3 = 8, ne 10: atmesti bandymai į seriją neįskaičiuoti.
        $this->travel(29)->minutes();
        $this->failLogin(self::ADMIN_EMAIL, '10.0.3.3');
        $this->travel(29)->minutes();
        $this->failLogin(self::ADMIN_EMAIL, '10.0.3.4');
        $this->travel(5)->minutes();
        $this->failLogin(self::ADMIN_EMAIL, '10.0.3.5');
        $this->assertCount(2, $this->channel->messages);
        $this->assertStringContainsString('REMINDER: 8 failed', $this->channel->messages[1]);
        $this->travel(31)->minutes();
        $this->failLogin(self::ADMIN_EMAIL, '10.0.3.2');
        $this->assertCount(3, $this->channel->messages);
        $this->assertStringStartsWith('ftdsk admin ALERT: 1 failed', $this->channel->messages[2]);
    }

    public function test_failures_are_alerted_once_per_series_with_a_reminder_while_they_go_on(): void
    {
        $this->createAdmin();

        foreach (range(1, 3) as $i) {
            $this->failLogin(self::ADMIN_EMAIL, "10.0.4.$i");
        }
        $this->assertCount(1, $this->channel->messages);
        $this->assertStringStartsWith('ftdsk admin ALERT: 1 failed admin login attempt(s) since', $this->channel->messages[0]);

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

    public function test_an_alert_that_cannot_be_sent_does_not_block_the_login_and_is_retried_after_a_pause(): void
    {
        $this->createAdmin();
        $this->channel->down = true;
        Log::spy();

        // Trys nesėkmės iš eilės: siųsti bandoma tik pirmą kartą, kitos laukia retry_after_seconds.
        foreach (range(1, 3) as $i) {
            $this->failLogin(self::ADMIN_EMAIL, "10.0.7.$i");
        }
        $this->loginAsAdmin()->assertRedirect('/admin');
        $this->assertAuthenticated('admin');
        Log::shouldHaveReceived('error')->with('Admin login alert not delivered.', Mockery::any())->twice();

        $this->channel->down = false;
        $this->post('/admin/logout');
        $this->app['auth']->forgetGuards();
        $this->travel(61)->seconds();
        $this->failLogin(self::ADMIN_EMAIL, '10.0.7.9');

        $this->assertCount(1, $this->channel->messages);
        // Pradžios žinutė taip ir nebuvo išsiųsta: ji ateina dabar, su visu skaičiumi.
        $this->assertStringStartsWith('ftdsk admin ALERT: 4 failed admin login attempt(s) since', $this->channel->messages[0]);
        $this->assertSame(['login_failed', 'login_failed', 'login_failed', 'login', 'logout', 'login_failed'], ActionLogEntry::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_logout_is_logged(): void
    {
        $admin = $this->createAdmin();
        $this->loginAsAdmin();

        $this->post('/admin/logout')->assertRedirect('/admin/login');

        $entry = ActionLogEntry::query()->where('action', 'logout')->sole();
        $this->assertSame($admin->id, $entry->actor_id);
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
