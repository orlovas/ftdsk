<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Alerts\AlertSender;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * Vienas „išsiųsti perspėjimą ir nenukristi“ metodas (DumpDatabase, SecondCopyMonitor, AdminLoginAlerts, ServerStarted).
 * Kvietėjų elgesį (ar įsiminti paleidimą, ar atidaryti epizodą) tikrina jų pačių testai.
 */
class AlertSenderTest extends TestCase
{
    private FakeAlertChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
    }

    public function test_a_delivered_message_returns_true_and_writes_nothing_to_the_log(): void
    {
        Log::spy();

        $this->assertTrue(app(AlertSender::class)->send('labas', 'Nepristatyta.'));

        $this->assertSame(['labas'], $this->channel->messages);
        Log::shouldNotHaveReceived('error');
    }

    public function test_an_unreachable_channel_returns_false_and_logs_the_reason_with_the_callers_context(): void
    {
        $this->channel->down = true;
        Log::spy();

        $this->assertFalse(app(AlertSender::class)->send('labas', 'Nepristatyta.', ['kind' => 'stale']));

        $this->assertSame([], $this->channel->messages);
        Log::shouldHaveReceived('error')->once()->with('Nepristatyta.', ['kind' => 'stale', 'error' => 'The fake channel is down.']);
    }

    public function test_a_badly_configured_channel_returns_false_instead_of_throwing(): void
    {
        $this->app->forgetInstance(AlertChannel::class);
        config(['ftdsk.alerts.driver' => 'carrier-pigeon']);
        Log::spy();

        $this->assertFalse(app(AlertSender::class)->send('labas', 'Nepristatyta.'));

        Log::shouldHaveReceived('error')->once()->with('Nepristatyta.', Mockery::on(fn (array $context): bool => array_keys($context) === ['error'] && $context['error'] !== ''));
    }

    public function test_a_bug_in_the_channel_is_not_swallowed(): void
    {
        $this->app->instance(AlertChannel::class, new class implements AlertChannel
        {
            public function send(string $message): void
            {
                throw new RuntimeException('klaida kode');
            }
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('klaida kode');

        app(AlertSender::class)->send('labas', 'Nepristatyta.');
    }
}
