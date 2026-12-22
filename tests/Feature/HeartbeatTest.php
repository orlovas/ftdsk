<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * Išorinis heartbeat (Q-076) ir žinutė apie serverio paleidimą (PR 7).
 */
class HeartbeatTest extends TestCase
{
    private FakeAlertChannel $channel;

    private string $uptime;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
        $this->uptime = (string) tempnam(sys_get_temp_dir(), 'uptime');
    }

    protected function tearDown(): void
    {
        unlink($this->uptime);

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pingedEvents(): array
    {
        return [
            'scheduler' => ['heartbeat', 'scheduler_url'],
            'database dump' => ['ftdsk:dump-database', 'database_dump_url'],
            'second copy check' => ['ftdsk:check-second-copy', 'second_copy_url'],
        ];
    }

    #[DataProvider('pingedEvents')]
    public function test_a_successful_run_pings_its_url_and_a_failed_one_does_not(string $event, string $setting): void
    {
        Http::fake(['*' => Http::response('OK')]);
        config(['ftdsk.heartbeat.'.$setting => 'https://hc-ping.com/'.$setting]);

        $this->finish($this->event($event), 1);
        Http::assertNothingSent();

        $this->finish($this->event($event), 0);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://hc-ping.com/'.$setting && $request->method() === 'GET');
    }

    public function test_the_scheduler_heartbeat_runs_every_five_minutes_and_without_a_url_nothing_is_sent(): void
    {
        Http::fake();
        config(['ftdsk.heartbeat.scheduler_url' => null]);

        $this->assertSame('*/5 * * * *', $this->event('heartbeat')->expression);
        $this->finish($this->event('heartbeat'), 0);

        Http::assertNothingSent();
    }

    public function test_an_unreachable_healthchecks_is_logged_without_the_secret_url(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);
        config(['ftdsk.heartbeat.scheduler_url' => 'https://hc-ping.com/secret-uuid']);
        Log::spy();

        $this->finish($this->event('heartbeat'), 0);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => ! str_contains((string) json_encode($context), 'secret-uuid') && $context['heartbeat'] === 'scheduler_url'
        );
    }

    public function test_an_unreachable_healthchecks_host_is_logged_without_the_url(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        config(['ftdsk.heartbeat.database_dump_url' => 'https://hc-ping.com/secret-uuid']);
        Log::spy();

        $this->finish($this->event('ftdsk:dump-database'), 0);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => ! str_contains((string) json_encode($context), 'secret-uuid')
        );
    }

    #[DataProvider('nonHttpsUrls')]
    public function test_a_non_https_heartbeat_url_is_skipped_and_logged_without_the_url(mixed $url): void
    {
        Http::fake();
        config(['ftdsk.heartbeat.scheduler_url' => $url]);
        Log::spy();

        $this->finish($this->event('heartbeat'), 0);

        Http::assertNothingSent();
        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context): bool => $context === ['heartbeat' => 'scheduler_url']
                && ! str_contains($message, 'secret-uuid')
                && ! str_contains($message, 'hc-ping.com')
        );
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function nonHttpsUrls(): array
    {
        return [
            'http' => ['http://hc-ping.com/secret-uuid'],
            'padded http' => ['  http://hc-ping.com/secret-uuid  '],
            'ftp' => ['ftp://hc-ping.com/secret-uuid'],
            'missing scheme' => ['hc-ping.com/secret-uuid'],
            'https without host' => ['https://'],
            'https triple slash' => ['https:///secret-uuid'],
            'https port only' => ['https://:443'],
            'non-string' => [123],
        ];
    }

    public function test_an_uppercase_https_heartbeat_url_is_still_sent(): void
    {
        Http::fake(['*' => Http::response('OK')]);
        config(['ftdsk.heartbeat.scheduler_url' => '  HTTPS://hc-ping.com/Ok  ']);

        $this->finish($this->event('heartbeat'), 0);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://hc-ping.com/Ok');
    }

    public function test_the_scheduler_heartbeat_fails_without_the_database_and_then_does_not_ping(): void
    {
        Http::fake();
        config(['ftdsk.heartbeat.scheduler_url' => 'https://hc-ping.com/scheduler']);
        config(['database.connections.broken' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'none', 'username' => 'none', 'password' => '']]);
        config(['database.default' => 'broken']);

        try {
            $this->event('heartbeat')->run($this->app);
            $this->fail('the heartbeat ran without a database');
        } catch (QueryException) {
            Http::assertNothingSent();
        }
    }

    public function test_a_recent_start_is_reported_once_and_an_old_one_never(): void
    {
        $this->travelTo('2026-12-07 04:10:00 UTC');

        file_put_contents($this->uptime, '7200.50 100.00');
        $this->artisan('ftdsk:server-started', ['--uptime-file' => $this->uptime])->assertSuccessful();
        $this->assertSame([], $this->channel->messages);

        file_put_contents($this->uptime, '480.20 10.00');
        $this->artisan('ftdsk:server-started', ['--uptime-file' => $this->uptime])->expectsOutput('reported')->assertSuccessful();
        $this->assertSame(['ftdsk: the server started at 2026-12-07 04:02 UTC and runs again (scheduler is up).'], $this->channel->messages);

        // Po 5 min. tas pats paleidimas (uptime išaugo tiek pat) – antros žinutės nėra.
        $this->travel(5)->minutes();
        file_put_contents($this->uptime, '781.90 10.00');
        $this->artisan('ftdsk:server-started', ['--uptime-file' => $this->uptime])->expectsOutput('this start is already reported');
        $this->assertCount(1, $this->channel->messages);

        // Kitas perkrovimas – nauja žinutė.
        file_put_contents($this->uptime, '60.00 1.00');
        $this->artisan('ftdsk:server-started', ['--uptime-file' => $this->uptime])->expectsOutput('reported');
        $this->assertCount(2, $this->channel->messages);
    }

    public function test_an_unsent_start_message_is_tried_again_on_the_next_run(): void
    {
        file_put_contents($this->uptime, '300.00 1.00');
        $this->channel->down = true;

        $this->artisan('ftdsk:server-started', ['--uptime-file' => $this->uptime])->assertFailed();
        $this->assertNull(Cache::get('alerts:server-started'));

        $this->channel->down = false;
        $this->artisan('ftdsk:server-started', ['--uptime-file' => $this->uptime])->expectsOutput('reported');
        $this->assertCount(1, $this->channel->messages);
    }

    public function test_the_start_check_is_scheduled(): void
    {
        $this->assertSame('*/5 * * * *', $this->event('ftdsk:server-started')->expression);
    }

    /**
     * Tas pats kelias, kaip tvarkaraštyje (ir runInBackground per schedule:finish): Event::finish().
     */
    private function finish(Event $event, int $exitCode): void
    {
        $event->finish($this->app, $exitCode);
    }

    private function event(string $name): Event
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => $event->description === $name || str_contains((string) $event->command, $name));

        $this->assertInstanceOf(Event::class, $event, $name);

        return $event;
    }
}
