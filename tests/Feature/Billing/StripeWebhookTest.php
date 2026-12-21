<?php

namespace Tests\Feature\Billing;

use App\Alerts\AlertChannel;
use App\Models\StripeEvent;
use App\Services\Billing\AfterCommitAlerts;
use App\Services\Billing\WebhookEvent;
use App\Services\Billing\WebhookHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * Stripe vebhukas (D-487, docs/billing.md): parašas pagal žalią kūną, kiekvienas įvykis apdorojamas vieną kartą, nežinomi
 * tipai užrašomi be turinio. Stripe nekviečiamas. Laikas sustabdytas.
 */
class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'whsec_test_only_not_a_real_secret';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-01 12:00:00');
        config([
            'ftdsk.billing.stripe_webhook_secret' => self::SECRET,
            'ftdsk.billing.webhook_tolerance_seconds' => 300,
            'ftdsk.billing.webhook_handlers' => [],
            'ftdsk.billing.allow_live_events' => false,
        ]);
        RecordingHandler::reset();
        AlertingTestHandler::reset();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_route_is_post_only_and_limited(): void
    {
        $route = Route::getRoutes()->getByName('stripe.webhook');

        $this->assertNotNull($route);
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('throttle:stripe-webhook', $route->gatherMiddleware());
        $this->assertSame('api/stripe/webhook', $route->uri());
    }

    public function test_a_request_without_a_signature_is_refused_and_leaves_no_trace(): void
    {
        $this->call('POST', route('stripe.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json'], $this->body('evt_1', 'invoice.paid'))
            ->assertStatus(400);

        $this->assertSame(0, StripeEvent::query()->count());
    }

    public function test_a_wrong_secret_an_old_timestamp_and_an_empty_secret_are_refused(): void
    {
        $body = $this->body('evt_1', 'invoice.paid');

        $this->send($body, $this->header($body, 'whsec_other'))->assertStatus(400);
        $this->send($body, $this->header($body, self::SECRET, Carbon::now()->subMinutes(10)->getTimestamp()))->assertStatus(400);

        config(['ftdsk.billing.stripe_webhook_secret' => '']);
        $this->send($body, $this->header($body, ''))->assertStatus(400);

        $this->assertSame(0, StripeEvent::query()->count());
    }

    public function test_a_body_changed_after_signing_is_refused(): void
    {
        $body = $this->body('evt_1', 'invoice.paid');
        $header = $this->header($body);

        $this->send($body.' ', $header)->assertStatus(400);
        $this->assertSame(0, StripeEvent::query()->count());
    }

    public function test_a_signed_body_that_is_not_an_event_is_refused(): void
    {
        foreach (['not json', '[]', '{"id":1,"type":"x"}', '{"id":"evt_1"}', '{"type":"invoice.paid"}'] as $body) {
            $this->send($body, $this->header($body))->assertStatus(400);
        }

        $this->assertSame(0, StripeEvent::query()->count());
    }

    public function test_an_oversized_body_is_refused_before_anything_is_stored(): void
    {
        config(['ftdsk.billing.webhook_max_bytes' => 100]);
        $body = $this->body('evt_1', 'invoice.paid', ['padding' => str_repeat('x', 200)]);

        $this->send($body, $this->header($body))->assertStatus(413);
        $this->assertSame(0, StripeEvent::query()->count());
    }

    public function test_an_unknown_type_is_recorded_as_processed_without_its_content(): void
    {
        $body = $this->body('evt_unknown', 'some.future.event', ['email' => 'buyer@example.test']);

        $this->send($body, $this->header($body))->assertOk();

        $event = StripeEvent::query()->findOrFail('evt_unknown');
        $this->assertSame('some.future.event', $event->type);
        $this->assertNotNull($event->processed_at);
        $this->assertEquals(Carbon::now(), $event->received_at);
        $this->assertSame(['id', 'type', 'received_at', 'processed_at'], Schema::getColumnListing('stripe_events'));
    }

    public function test_a_known_type_runs_its_handler_once_and_a_repeat_runs_nothing(): void
    {
        config(['ftdsk.billing.webhook_handlers' => ['invoice.paid' => RecordingHandler::class]]);
        $body = $this->body('evt_1', 'invoice.paid', ['marker' => 'm1']);

        $this->send($body, $this->header($body))->assertOk();
        $this->send($body, $this->header($body))->assertOk();

        $this->assertSame(['evt_1:m1'], RecordingHandler::$seen);
        $this->assertSame(1, StripeEvent::query()->count());
    }

    public function test_a_failed_handler_answers_500_keeps_the_event_unprocessed_and_the_next_delivery_runs_it(): void
    {
        config(['ftdsk.billing.webhook_handlers' => ['invoice.paid' => RecordingHandler::class]]);
        $body = $this->body('evt_1', 'invoice.paid', ['marker' => 'm1']);

        RecordingHandler::$fail = true;
        $this->send($body, $this->header($body))->assertStatus(500);
        $this->assertNull(StripeEvent::query()->findOrFail('evt_1')->processed_at);

        RecordingHandler::$fail = false;
        $this->send($body, $this->header($body))->assertOk();
        $this->assertNotNull(StripeEvent::query()->findOrFail('evt_1')->processed_at);
        $this->assertSame(['evt_1:m1'], RecordingHandler::$seen);
    }

    public function test_the_handler_gets_the_event_object_and_its_time(): void
    {
        config(['ftdsk.billing.webhook_handlers' => ['invoice.paid' => RecordingHandler::class]]);
        $body = $this->body('evt_2', 'invoice.paid', ['marker' => 'm2'], created: 1_800_000_000);

        $this->send($body, $this->header($body))->assertOk();

        $this->assertSame(1_800_000_000, RecordingHandler::$created);
    }

    public function test_live_mode_events_are_ignored_until_allowed(): void
    {
        config(['ftdsk.billing.webhook_handlers' => ['invoice.paid' => RecordingHandler::class]]);
        $body = $this->body('evt_live', 'invoice.paid', ['marker' => 'live'], live: true);

        Log::spy();
        $this->send($body, $this->header($body))->assertOk();
        $this->assertSame([], RecordingHandler::$seen);
        $this->assertNull(StripeEvent::query()->findOrFail('evt_live')->processed_at);
        Log::shouldHaveReceived('warning')->with('Stripe live event skipped because allow_live_events is false.', ['event' => 'evt_live', 'type' => 'invoice.paid'])->once();

        config(['ftdsk.billing.allow_live_events' => true]);
        $this->send($body, $this->header($body))->assertOk();
        $this->assertSame(['evt_live:live'], RecordingHandler::$seen);
        RecordingHandler::$seen = [];
        $other = $this->body('evt_live2', 'invoice.paid', ['marker' => 'live2'], live: true);
        $this->send($other, $this->header($other))->assertOk();
        $this->assertSame(['evt_live2:live2'], RecordingHandler::$seen);
    }

    public function test_the_webhook_does_not_depend_on_the_purchase_flag(): void
    {
        config(['ftdsk.billing.enabled' => false]);
        $body = $this->body('evt_flag', 'some.future.event');

        $this->send($body, $this->header($body))->assertOk();
    }

    public function test_after_commit_and_rollback_alerts_are_isolated(): void
    {
        config(['ftdsk.billing.webhook_handlers' => ['invoice.paid' => AlertingTestHandler::class]]);
        $channel = $this->app->make(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        AlertingTestHandler::$fail = true;
        $failBody = $this->body('evt_alert_fail', 'invoice.paid');
        $this->send($failBody, $this->header($failBody))->assertStatus(500);
        $this->assertSame(['rollback:evt_alert_fail'], $channel->messages);

        AlertingTestHandler::$fail = false;
        $okBody = $this->body('evt_alert_ok', 'invoice.paid');
        $this->send($okBody, $this->header($okBody))->assertOk();
        $this->assertSame(['rollback:evt_alert_fail', 'commit:evt_alert_ok'], $channel->messages);

        $alerts = $this->app->make(AfterCommitAlerts::class);
        $alerts->send('commit:direct', 'Direct commit failed.');
        $alerts->sendOnRollback('rollback:direct', 'Direct rollback failed.');
        $alerts->flushRollback();
        $alerts->flush();
        $this->assertSame(['rollback:evt_alert_fail', 'commit:evt_alert_ok', 'rollback:direct'], $channel->messages);

        $alerts->send('commit:direct2', 'Direct commit failed.');
        $alerts->sendOnRollback('rollback:direct2', 'Direct rollback failed.');
        $alerts->flush();
        $alerts->flushRollback();
        $this->assertSame(['rollback:evt_alert_fail', 'commit:evt_alert_ok', 'rollback:direct', 'commit:direct2'], $channel->messages);
    }

    /**
     * @return TestResponse<Response>
     */
    private function send(string $body, string $header): TestResponse
    {
        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $header,
        ], $body);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function body(string $id, string $type, array $object = [], int $created = 1_800_000_000, bool $live = false): string
    {
        return (string) json_encode([
            'id' => $id,
            'object' => 'event',
            'type' => $type,
            'created' => $created,
            'livemode' => $live,
            'data' => ['object' => $object],
        ]);
    }

    private function header(string $body, string $secret = self::SECRET, ?int $at = null): string
    {
        $at ??= Carbon::now()->getTimestamp();

        return 't='.$at.',v1='.hash_hmac('sha256', $at.'.'.$body, $secret);
    }
}

/**
 * Testo apdorotojas: įrašo, ką gavo; gali „nukristi“.
 */
final class RecordingHandler implements WebhookHandler
{
    /** @var list<string> */
    public static array $seen = [];

    public static bool $fail = false;

    public static ?int $created = null;

    public static function reset(): void
    {
        self::$seen = [];
        self::$fail = false;
        self::$created = null;
    }

    public function handle(WebhookEvent $event): void
    {
        if (self::$fail) {
            throw new RuntimeException('The test handler was told to fail.');
        }

        self::$seen[] = $event->id.':'.$event->string('marker');
        self::$created = $event->created;
    }
}

/**
 * Testo apdorotojas: kaupia abiejų tipų perspėjimus, kad būtų galima patikrinti jų atskyrimą.
 */
final class AlertingTestHandler implements WebhookHandler
{
    public static bool $fail = false;

    public static function reset(): void
    {
        self::$fail = false;
    }

    public function __construct(private readonly AfterCommitAlerts $alerts) {}

    public function handle(WebhookEvent $event): void
    {
        $this->alerts->send('commit:'.$event->id, 'Commit alert failed.');
        $this->alerts->sendOnRollback('rollback:'.$event->id, 'Rollback alert failed.');

        if (self::$fail) {
            throw new RuntimeException('The alerting test handler was told to fail.');
        }
    }
}
