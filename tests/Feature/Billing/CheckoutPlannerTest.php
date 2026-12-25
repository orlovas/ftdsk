<?php

namespace Tests\Feature\Billing;

use App\Enums\BillingInterval;
use App\Enums\Plan;
use App\Exceptions\PurchaseNotAvailable;
use App\Models\Account;
use App\Services\CheckoutPlanner;
use App\Services\PaymentGateway;
use App\Support\CheckoutSessionRequest;
use App\Support\Locales;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

/**
 * Checkout Session parametrai (B10, D-269, D-483): kada trial_end, kada billing_cycle_anchor, kuri kaina. Be Stripe SDK:
 * tikrinamas masyvas, kurį adapteris perduos Stripe. Laikas sustabdytas.
 */
class CheckoutPlannerTest extends TestCase
{
    private const string NOW = '2027-03-01 12:00:00';

    private const string SUCCESS = 'https://ftd.test/app/billing/return';

    private const string CANCEL = 'https://ftd.test/app/billing/cancelled';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        config([
            'ftdsk.billing.window_days' => 30,
            'ftdsk.billing.trial_end_min_hours' => 48,
            'ftdsk.billing.checkout_session_minutes' => 60,
            'ftdsk.billing.prices' => [
                'month' => ['normal' => 'price_m', 'invited' => 'price_m_inv'],
                'year' => ['normal' => 'price_y', 'invited' => 'price_y_inv'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_free_account_pays_now_for_a_period_that_starts_now(): void
    {
        $params = $this->plan($this->account(Plan::Free, null))->toStripeParameters();

        $this->assertSame('subscription', $params['mode']);
        $this->assertSame([['price' => 'price_m', 'quantity' => 1]], $params['line_items']);
        $this->assertArrayNotHasKey('trial_end', $params['subscription_data']);
        $this->assertArrayNotHasKey('billing_cycle_anchor', $params['subscription_data']);
        $this->assertArrayNotHasKey('proration_behavior', $params['subscription_data']);
    }

    public function test_the_card_is_always_collected_and_the_session_expires_after_the_configured_minutes(): void
    {
        $params = $this->plan($this->account(Plan::Free, null))->toStripeParameters();

        $this->assertSame('always', $params['payment_method_collection']);
        $this->assertSame(Carbon::now()->addMinutes(60)->getTimestamp(), $params['expires_at']);
        $this->assertSame(self::SUCCESS, $params['success_url']);
        $this->assertSame(self::CANCEL, $params['cancel_url']);
        $this->assertSame(Locales::default(), $params['locale']);
        $this->assertSame('01HACCOUNT', $params['client_reference_id']);
        $this->assertSame(['account_id' => '01HACCOUNT'], $params['subscription_data']['metadata']);
    }

    public function test_inside_the_window_the_first_charge_is_on_plan_until(): void
    {
        $until = Carbon::now()->addDays(10);

        $params = $this->plan($this->account(Plan::Plus, $until))->toStripeParameters();

        $this->assertSame($until->getTimestamp(), $params['subscription_data']['trial_end']);
        $this->assertArrayNotHasKey('billing_cycle_anchor', $params['subscription_data']);
        $this->assertArrayNotHasKey('proration_behavior', $params['subscription_data']);
    }

    public function test_closer_than_the_stripe_minimum_the_cycle_is_anchored_without_a_trial(): void
    {
        $until = Carbon::now()->addHours(30);

        $params = $this->plan($this->account(Plan::Plus, $until))->toStripeParameters();

        $this->assertSame($until->getTimestamp(), $params['subscription_data']['billing_cycle_anchor']);
        $this->assertSame('none', $params['subscription_data']['proration_behavior']);
        $this->assertArrayNotHasKey('trial_end', $params['subscription_data']);
    }

    public function test_the_window_is_recomputed_at_session_creation(): void
    {
        $until = Carbon::now()->addHours(60);
        $account = $this->account(Plan::Plus, $until);

        $first = $this->plan($account)->toStripeParameters();
        Carbon::setTestNow(Carbon::now()->addHours(12));
        $second = $this->plan($account)->toStripeParameters();

        $this->assertArrayHasKey('trial_end', $first['subscription_data']);
        $this->assertArrayHasKey('billing_cycle_anchor', $second['subscription_data']);
    }

    public function test_a_dispute_mark_refuses_checkout(): void
    {
        $account = $this->account(Plan::Free, null);
        $account->payment_disputed_at = Carbon::now();

        $this->expectException(PurchaseNotAvailable::class);
        $this->plan($account);
    }

    public function test_draft_terms_version_is_refused_in_live_mode_and_logs_without_secrets(): void
    {
        $gateway = new FakePaymentGateway;
        $gateway->live = true;
        $this->app->instance(PaymentGateway::class, $gateway);
        config(['ftdsk.billing.terms_version' => 'draft-2026-12', 'ftdsk.billing.allow_live_events' => false]);
        Log::spy();

        try {
            $this->plan($this->account(Plan::Free, null));
            $this->fail('Draft terms must be refused with a live key.');
        } catch (PurchaseNotAvailable) {
            Log::shouldHaveReceived('warning')->with(
                'Billing purchase refused because terms_version is still a draft in live mode.',
                ['terms_version' => 'draft-2026-12', 'allow_live_events' => false, 'live_key' => true],
            )->once();
        }

        $gateway->live = false;
        config(['ftdsk.billing.terms_version' => 'Draft-2026-12', 'ftdsk.billing.allow_live_events' => true]);

        try {
            $this->plan($this->account(Plan::Free, null));
            $this->fail('Draft terms must be refused when allow_live_events is true.');
        } catch (PurchaseNotAvailable) {
            Log::shouldHaveReceived('warning')->with(
                'Billing purchase refused because terms_version is still a draft in live mode.',
                ['terms_version' => 'Draft-2026-12', 'allow_live_events' => true, 'live_key' => false],
            )->once();
        }

        $gateway->live = true;
        config(['ftdsk.billing.terms_version' => '', 'ftdsk.billing.allow_live_events' => false]);

        try {
            $this->plan($this->account(Plan::Free, null));
            $this->fail('Empty terms_version must be refused with a live key.');
        } catch (PurchaseNotAvailable) {
            Log::shouldHaveReceived('warning')->with(
                'Billing purchase refused because terms_version is still a draft in live mode.',
                ['terms_version' => '', 'allow_live_events' => false, 'live_key' => true],
            )->once();
        }

        $gateway->live = true;
        config(['ftdsk.billing.terms_version' => '2026-12-21', 'ftdsk.billing.allow_live_events' => true]);
        $params = $this->plan($this->account(Plan::Free, null))->toStripeParameters();
        $this->assertSame('subscription', $params['mode']);
    }

    public function test_a_live_key_without_live_events_sells_nothing(): void
    {
        $gateway = new FakePaymentGateway;
        $gateway->live = true;
        $this->app->instance(PaymentGateway::class, $gateway);
        config(['ftdsk.billing.terms_version' => '2027-03-01', 'ftdsk.billing.allow_live_events' => false]);
        Log::spy();

        $this->assertTrue(app(CheckoutPlanner::class)->liveEventsIgnored());

        try {
            $this->plan($this->account(Plan::Free, null));
            $this->fail('Stripe would charge the client and the webhook would be skipped.');
        } catch (PurchaseNotAvailable) {
            Log::shouldHaveReceived('error')->with('Billing purchase refused: the Stripe key is live, but STRIPE_ALLOW_LIVE_EVENTS is false.')->once();
        }

        config(['ftdsk.billing.allow_live_events' => true]);
        $this->assertFalse(app(CheckoutPlanner::class)->liveEventsIgnored());

        $gateway->live = false;
        config(['ftdsk.billing.allow_live_events' => false]);
        $this->assertFalse(app(CheckoutPlanner::class)->liveEventsIgnored(), 'Test režimo pirkimas veikia ir be gyvų įvykių.');
    }

    public function test_the_yearly_interval_uses_the_yearly_price(): void
    {
        $params = $this->plan($this->account(Plan::Free, null), BillingInterval::Year)->toStripeParameters();

        $this->assertSame('price_y', $params['line_items'][0]['price']);
    }

    public function test_an_invited_account_gets_the_invited_price_while_the_guarantee_lasts(): void
    {
        $account = $this->account(Plan::Free, null);
        $account->price_locked_until = Carbon::now()->addDay()->startOfDay();

        $this->assertSame('price_m_inv', $this->plan($account)->toStripeParameters()['line_items'][0]['price']);
        $this->assertSame('price_y_inv', $this->plan($account, BillingInterval::Year)->toStripeParameters()['line_items'][0]['price']);
    }

    public function test_the_guarantee_covers_its_last_day_and_not_the_day_after(): void
    {
        $account = $this->account(Plan::Free, null);
        $account->price_locked_until = Carbon::parse('2027-03-01')->startOfDay();

        $this->assertSame('price_m_inv', $this->plan($account)->toStripeParameters()['line_items'][0]['price']);

        Carbon::setTestNow('2027-03-02 00:00:01');

        $this->assertSame('price_m', $this->plan($account)->toStripeParameters()['line_items'][0]['price']);
    }

    public function test_an_existing_stripe_customer_is_reused_otherwise_the_email_is_sent(): void
    {
        $new = $this->account(Plan::Free, null);
        $new->email = 'photo@example.test';
        $params = $this->plan($new)->toStripeParameters();
        $this->assertSame('photo@example.test', $params['customer_email']);
        $this->assertArrayNotHasKey('customer', $params);

        $known = $this->account(Plan::Free, null);
        $known->email = 'photo@example.test';
        $known->stripe_customer_id = 'cus_123';
        $params = $this->plan($known)->toStripeParameters();
        $this->assertSame('cus_123', $params['customer']);
        $this->assertArrayNotHasKey('customer_email', $params);
    }

    public function test_the_button_is_not_there_before_the_window_opens(): void
    {
        $this->expectException(PurchaseNotAvailable::class);

        $this->plan($this->account(Plan::Plus, Carbon::now()->addDays(31)));
    }

    public function test_plus_without_an_end_date_cannot_be_bought(): void
    {
        $this->expectException(PurchaseNotAvailable::class);

        $this->plan($this->account(Plan::Plus, null));
    }

    public function test_an_account_with_a_live_subscription_cannot_start_another(): void
    {
        foreach (['trialing', 'active', 'past_due', 'incomplete'] as $status) {
            $account = $this->account(Plan::Free, null);
            $account->stripe_subscription_id = 'sub_1';
            $account->subscription_status = $status;

            try {
                $this->plan($account);
                $this->fail("$status must block a new purchase.");
            } catch (PurchaseNotAvailable) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_unpaid_subscription_still_blocks_a_new_purchase(): void
    {
        $account = $this->account(Plan::Free, null);
        $account->stripe_subscription_id = 'sub_1';
        $account->subscription_status = 'unpaid';

        $this->expectException(PurchaseNotAvailable::class);

        $this->plan($account);
    }

    public function test_only_a_card_is_offered_in_checkout(): void
    {
        $params = $this->plan($this->account(Plan::Free, null))->toStripeParameters();

        $this->assertSame(['card'], $params['allowed_payment_method_types']);
        $this->assertArrayNotHasKey('payment_method_types', $params);
    }

    public function test_only_a_card_is_offered_in_the_future_setup_mode_too(): void
    {
        $request = new CheckoutSessionRequest('acc', BillingInterval::Month, 'price_m', self::SUCCESS, self::CANCEL, Carbon::now()->addHour(), 'lt');

        $this->assertSame(['card'], CheckoutSessionRequest::cardOnly());
        $this->assertSame(CheckoutSessionRequest::cardOnly(), $request->toStripeParameters()['allowed_payment_method_types']);
    }

    public function test_a_cancelled_subscription_does_not_block_a_new_purchase(): void
    {
        $account = $this->account(Plan::Free, null);
        $account->stripe_subscription_id = 'sub_1';
        $account->subscription_status = 'canceled';

        $this->assertSame('subscription', $this->plan($account)->toStripeParameters()['mode']);
    }

    public function test_a_missing_price_id_stops_with_a_message_that_has_no_secrets(): void
    {
        config(['ftdsk.billing.prices.month.normal' => '']);

        try {
            $this->plan($this->account(Plan::Free, null));
            $this->fail('A missing price id must stop the purchase.');
        } catch (RuntimeException $e) {
            $this->assertSame('Stripe price id is not configured: month/normal.', $e->getMessage());
        }
    }

    private function plan(Account $account, BillingInterval $interval = BillingInterval::Month): CheckoutSessionRequest
    {
        return app(CheckoutPlanner::class)->plan($account, $interval, self::SUCCESS, self::CANCEL);
    }

    private function account(Plan $plan, ?Carbon $planUntil): Account
    {
        $account = new Account(['plan' => $plan]);
        $account->forceFill(['id' => '01HACCOUNT']);
        $account->plan_until = $planUntil;

        return $account;
    }
}
