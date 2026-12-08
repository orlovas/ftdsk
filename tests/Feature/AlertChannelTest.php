<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Alerts\AlertChannelUnavailable;
use App\Alerts\LogAlertChannel;
use App\Alerts\TelegramAlertChannel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/**
 * B-02, PR 6c: kanalas, kuriuo operatoriui siunčiami perspėjimai (D-051). Tikrų reikšmių čia nėra: žetonas ir čato
 * id išgalvoti, užklausos į tikrą Telegram neina (Http::fake, preventStrayRequests).
 */
class AlertChannelTest extends TestCase
{
    // Šis testas tikrina tikrų kanalų parinkimą, todėl bendro FakeAlertChannel (Q-091, TestCase) nenaudoja.
    protected bool $usesRealAlertChannel = true;

    private const TOKEN = '123456:TEST-token_value';

    private const CHAT = '-1001234567890';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_telegram_gets_the_message_for_the_configured_chat(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->telegram()->send('Hello');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.self::TOKEN.'/sendMessage'
            && $request['chat_id'] === self::CHAT
            && $request['text'] === 'Hello');
    }

    public function test_a_very_long_message_is_cut_to_what_telegram_accepts(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->telegram()->send(str_repeat('ž', 5000));

        Http::assertSent(fn (Request $request): bool => mb_strlen($request['text']) === 4000);
    }

    public function test_a_refusal_from_telegram_is_reported_without_the_token(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)]);

        try {
            $this->telegram()->send('Hello');
            $this->fail('AlertChannelUnavailable expected.');
        } catch (AlertChannelUnavailable $exception) {
            $this->assertStringContainsString('400', $exception->getMessage());
            $this->assertStringContainsString('chat not found', $exception->getMessage());
            $this->assertStringNotContainsString(self::TOKEN, $exception->getMessage());
        }
    }

    public function test_a_connection_error_is_reported_without_the_url_that_holds_the_token(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out for https://api.telegram.org/bot'.self::TOKEN.'/sendMessage'));

        try {
            $this->telegram()->send('Hello');
            $this->fail('AlertChannelUnavailable expected.');
        } catch (AlertChannelUnavailable $exception) {
            $this->assertStringNotContainsString(self::TOKEN, $exception->getMessage());
            $this->assertStringNotContainsString('bot', $exception->getMessage());
        }
    }

    public function test_any_other_failure_of_the_http_client_is_reported_by_class_only(): void
    {
        Http::fake(fn () => throw new RuntimeException('Too many redirects for https://api.telegram.org/bot'.self::TOKEN.'/sendMessage'));

        try {
            $this->telegram()->send('Hello');
            $this->fail('AlertChannelUnavailable expected.');
        } catch (AlertChannelUnavailable $exception) {
            $this->assertStringContainsString(RuntimeException::class, $exception->getMessage());
            $this->assertStringNotContainsString(self::TOKEN, $exception->getMessage());
        }
    }

    public function test_a_token_with_a_trailing_newline_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TelegramAlertChannel(['token' => self::TOKEN."\n", 'chat_id' => self::CHAT, 'timeout_seconds' => 10]);
    }

    public function test_a_missing_or_malformed_setting_is_a_configuration_error_that_does_not_echo_the_value(): void
    {
        foreach ([['token' => null, 'chat_id' => self::CHAT], ['token' => self::TOKEN, 'chat_id' => ''], ['token' => '', 'chat_id' => '']] as $config) {
            try {
                new TelegramAlertChannel($config + ['timeout_seconds' => 10]);
                $this->fail('InvalidArgumentException expected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('is not set', $exception->getMessage());
            }
        }

        try {
            new TelegramAlertChannel(['token' => 'secret/with/slashes', 'chat_id' => self::CHAT, 'timeout_seconds' => 10]);
            $this->fail('InvalidArgumentException expected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringNotContainsString('secret', $exception->getMessage());
        }
    }

    public function test_the_log_channel_only_writes_to_the_log(): void
    {
        Log::spy();

        (new LogAlertChannel)->send('Hello');

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['message' => 'Hello']);
        Http::assertNothingSent();
    }

    public function test_the_channel_is_the_log_one_unless_the_configuration_says_otherwise(): void
    {
        config(['ftdsk.alerts.driver' => 'log']);

        $this->assertInstanceOf(LogAlertChannel::class, $this->app->make(AlertChannel::class));
    }

    public function test_an_unknown_driver_is_a_configuration_error(): void
    {
        config(['ftdsk.alerts.driver' => 'carrier-pigeon']);

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(AlertChannel::class);
    }

    public function test_telegram_is_refused_locally_unless_explicitly_allowed(): void
    {
        config(['ftdsk.alerts.driver' => 'telegram', 'ftdsk.alerts.telegram' => $this->telegramConfig() + ['allow_in_local' => false]]);

        foreach (['local', 'testing'] as $environment) {
            $this->app['env'] = $environment;

            try {
                $this->app->make(AlertChannel::class);
                $this->fail('InvalidArgumentException expected in '.$environment.'.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('ALERTS_TELEGRAM_ALLOW_LOCAL', $exception->getMessage());
            }
        }

        config(['ftdsk.alerts.telegram.allow_in_local' => true]);

        $this->assertInstanceOf(TelegramAlertChannel::class, $this->app->make(AlertChannel::class));
    }

    public function test_production_builds_the_telegram_channel_only_with_a_token_and_a_chat(): void
    {
        $this->app['env'] = 'production';
        config(['ftdsk.alerts.driver' => 'telegram', 'ftdsk.alerts.telegram' => $this->telegramConfig() + ['allow_in_local' => false]]);

        $this->assertInstanceOf(TelegramAlertChannel::class, $this->app->make(AlertChannel::class));

        config(['ftdsk.alerts.telegram.token' => null]);

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(AlertChannel::class);
    }

    public function test_the_env_example_holds_no_real_values_and_defaults_to_the_log_channel(): void
    {
        $env = (string) file_get_contents(base_path('.env.example'));

        $this->assertSame(1, preg_match('/^ALERTS_DRIVER=log$/m', $env));
        // Žetonas ir čato id – tik komentaruose: tikras reikšmes deda Sergej savo .env.
        $this->assertSame(0, preg_match('/^TELEGRAM_BOT_TOKEN=\S/m', $env));
        $this->assertSame(0, preg_match('/^TELEGRAM_CHAT_ID=\S/m', $env));
        $this->assertSame(0, preg_match('/^ALERTS_TELEGRAM_ALLOW_LOCAL=true/m', $env));
    }

    private function telegram(): TelegramAlertChannel
    {
        return new TelegramAlertChannel($this->telegramConfig());
    }

    /**
     * @return array{token: string, chat_id: string, timeout_seconds: int}
     */
    private function telegramConfig(): array
    {
        return ['token' => self::TOKEN, 'chat_id' => self::CHAT, 'timeout_seconds' => 10];
    }
}
