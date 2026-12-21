<?php

namespace Tests\Feature\Billing;

use App\Enums\BillingInterval;
use App\Enums\Plan;
use App\Exceptions\PaymentGatewayFailed;
use App\Exceptions\SubscriptionActionNotAvailable;
use App\Models\Account;
use App\Services\Billing\SubscriptionManager;
use App\Services\PaymentGateway;
use App\Support\CardUpdateRequest;
use App\Support\SubscriptionDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakePaymentGateway;
use Tests\Support\SendsStripeEvents;
use Tests\TestCase;

/**
 * Prenumeratos valdymas kabinete (billing-cabinet): atšaukti, atnaujinti, keisti kortelę, mėnuo ↔ metai (D-267, D-269, D-493).
 * Visi Stripe veiksmai eina per PaymentGateway; čia – netikras šliuzas. Planas (plan_until) nė vienu veiksmu nejudinamas:
 * jį keičia tik vebhukas.
 */
class SubscriptionManagerTest extends TestCase
{
    use RefreshDatabase;
    use SendsStripeEvents;

    private Account $account;

    private FakePaymentGateway $gateway;

    private SubscriptionManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-04-12 09:00:00');
        $this->useWebhookSecret();
        config(['ftdsk.billing.prices' => [
            'month' => ['normal' => 'price_m', 'invited' => 'price_m_inv'],
            'year' => ['normal' => 'price_y', 'invited' => 'price_y_inv'],
        ]]);
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
        $this->manager = $this->app->make(SubscriptionManager::class);

        $this->account = $this->accountOf($this->signIn());
        $this->account->forceFill([
            'plan' => Plan::Plus,
            'plan_until' => Carbon::parse('2027-05-11 23:59:59', 'UTC'),
            'stripe_customer_id' => 'cus_1',
            'stripe_subscription_id' => 'sub_1',
            'subscription_interval' => 'month',
            'subscription_status' => 'active',
        ])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_cancel_after_payment_ends_the_subscription_at_the_period_end_and_leaves_plan_until(): void
    {
        $this->manager->cancel($this->account);

        $this->assertSame([['sub_1', false]], $this->gateway->cancellations);
        $account = $this->fresh();
        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), $account->subscription_cancel_at);
        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), $account->plan_until);
        $this->assertSame(Plan::Plus, $account->plan);
    }

    public function test_cancel_in_the_trial_cancels_at_once_so_no_invoice_can_follow_and_still_leaves_plan_until(): void
    {
        $this->account->forceFill(['subscription_status' => 'trialing', 'plan' => Plan::Free, 'plan_until' => null])->save();

        $this->manager->cancel($this->account);

        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        $account = $this->fresh();
        $this->assertEquals(Carbon::now(), $account->subscription_cancel_at);
        $this->assertNull($account->plan_until);
    }

    public function test_cancel_after_payment_first_removes_a_scheduled_interval_change(): void
    {
        $this->manager->cancel($this->account);

        $this->assertSame(['sub_1'], $this->gateway->reverted);
        $this->assertSame([['sub_1', false]], $this->gateway->cancellations);
    }

    public function test_an_unpaid_subscription_can_be_cancelled_at_once(): void
    {
        $this->account->forceFill(['subscription_status' => 'unpaid'])->save();

        $this->manager->cancel($this->account);

        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        $this->assertSame([], $this->gateway->reverted);
    }

    public function test_cancel_is_refused_without_a_live_subscription_or_when_already_cancelled(): void
    {
        $this->account->forceFill(['subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();
        $this->assertRefused(fn () => $this->manager->cancel($this->account));

        $this->account->forceFill(['subscription_cancel_at' => null, 'stripe_subscription_id' => null])->save();
        $this->assertRefused(fn () => $this->manager->cancel($this->account));

        $this->assertSame([], $this->gateway->cancellations);
    }

    public function test_a_stripe_failure_changes_nothing(): void
    {
        $this->gateway->fails = true;

        try {
            $this->manager->cancel($this->account);
            $this->fail('The gateway failure must reach the caller.');
        } catch (PaymentGatewayFailed) {
            $this->assertNull($this->fresh()->subscription_cancel_at);
        }
    }

    public function test_resume_takes_the_cancel_back_before_the_end(): void
    {
        $this->account->forceFill(['subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();

        $this->manager->resume($this->account);

        $this->assertSame(['sub_1'], $this->gateway->resumed);
        $this->assertNull($this->fresh()->subscription_cancel_at);
    }

    public function test_resume_is_refused_when_not_cancelled_in_the_trial_or_after_the_end(): void
    {
        $this->assertRefused(fn () => $this->manager->resume($this->account));

        $this->account->forceFill(['subscription_cancel_at' => Carbon::now(), 'subscription_status' => 'trialing'])->save();
        $this->assertRefused(fn () => $this->manager->resume($this->account));

        $this->account->forceFill(['subscription_status' => 'active', 'plan_until' => Carbon::parse('2027-04-01 23:59:59', 'UTC')])->save();
        $this->assertRefused(fn () => $this->manager->resume($this->account));

        $this->account->forceFill(['subscription_status' => 'unpaid', 'plan_until' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();
        $this->assertRefused(fn () => $this->manager->resume($this->account));

        $this->account->forceFill(['subscription_status' => 'active', 'payment_disputed_at' => Carbon::now()])->save();
        $this->assertRefused(fn () => $this->manager->resume($this->account));

        $this->assertSame([], $this->gateway->resumed);
    }

    public function test_the_card_session_is_a_card_only_setup_session_for_this_customer_and_subscription(): void
    {
        $redirect = $this->manager->cardUpdate($this->account, 'https://ftd.example/app/billing/card', 'https://ftd.example/app/billing');

        $this->assertSame(FakePaymentGateway::URL, $redirect->url);
        $this->assertSame(['cus_1'], $this->gateway->expiredSessionsFor);
        $this->assertSame(['expire:cus_1', 'createCard:cus_1'], $this->gateway->order);
        $request = $this->gateway->cardSessions[0];
        $this->assertInstanceOf(CardUpdateRequest::class, $request);
        $parameters = $request->toStripeParameters();
        $this->assertSame('setup', $parameters['mode']);
        $this->assertSame('cus_1', $parameters['customer']);
        $this->assertSame(['card'], $parameters['allowed_payment_method_types']);
        $this->assertArrayNotHasKey('payment_method_types', $parameters);
        $this->assertSame('eur', $parameters['currency']);
        $this->assertSame('https://ftd.example/app/billing/card', $parameters['success_url']);
        $this->assertSame('https://ftd.example/app/billing', $parameters['cancel_url']);
        $this->assertSame(['subscription_id' => 'sub_1', 'account_id' => $this->account->id], $parameters['setup_intent_data']['metadata']);
        $this->assertArrayNotHasKey('line_items', $parameters);
    }

    public function test_the_card_session_is_refused_without_a_live_subscription(): void
    {
        $this->account->forceFill(['stripe_subscription_id' => null])->save();

        $this->assertRefused(fn () => $this->manager->cardUpdate($this->account, 'https://x.test/a', 'https://x.test/b'));
    }

    public function test_a_finished_card_session_sets_the_new_card_on_the_customer_and_the_subscription(): void
    {
        $this->setupSession('cs_1', 'seti_1')->assertOk();

        $this->assertSame([['seti_1', 'cus_1', 'sub_1']], $this->gateway->newCards);
    }

    public function test_a_subscription_checkout_or_an_unknown_customer_does_not_touch_the_card(): void
    {
        $this->stripeEvent('checkout.session.completed', ['id' => 'cs_2', 'mode' => 'subscription', 'customer' => 'cus_1', 'subscription' => 'sub_1'])->assertOk();
        $this->setupSession('cs_3', 'seti_3', customer: 'cus_unknown')->assertOk();
        $this->account->forceFill(['stripe_subscription_id' => null])->save();
        $this->setupSession('cs_4', 'seti_4')->assertOk();

        $this->assertSame([], $this->gateway->newCards);
    }

    public function test_a_skipped_card_update_returns_200_without_retrying(): void
    {
        $this->gateway->cardUpdateReturns = false;

        $this->setupSession('cs_skip', 'seti_skip')->assertOk();

        $this->assertSame([], $this->gateway->newCards);
    }

    public function test_the_interval_change_is_scheduled_with_the_right_price_and_never_prorated_by_us(): void
    {
        $this->manager->changeInterval($this->account, BillingInterval::Year);

        $this->assertSame([['sub_1', 'price_y', 'year']], $this->gateway->scheduled);
        $this->assertSame('month', $this->fresh()->subscription_interval);
        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_the_invited_price_is_kept_while_the_guarantee_lasts(): void
    {
        $this->account->forceFill(['price_locked_until' => '2030-03-31'])->save();

        $this->manager->changeInterval($this->account, BillingInterval::Year);

        $this->assertSame([['sub_1', 'price_y_inv', 'year']], $this->gateway->scheduled);
    }

    public function test_the_interval_change_is_refused_for_the_same_interval_in_the_trial_or_when_cancelled(): void
    {
        $this->assertRefused(fn () => $this->manager->changeInterval($this->account, BillingInterval::Month));

        $this->account->forceFill(['subscription_status' => 'trialing'])->save();
        $this->assertRefused(fn () => $this->manager->changeInterval($this->account, BillingInterval::Year));

        $this->account->forceFill(['subscription_status' => 'active', 'subscription_cancel_at' => Carbon::now()])->save();
        $this->assertRefused(fn () => $this->manager->changeInterval($this->account, BillingInterval::Year));

        $this->account->forceFill(['subscription_cancel_at' => null])->save();
        $this->gateway->details['sub_1'] = new SubscriptionDetails(null, null, 'price_y', Carbon::now()->addMonth()->getTimestamp());
        $this->assertRefused(fn () => $this->manager->changeInterval($this->account, BillingInterval::Year));

        $this->assertSame([], $this->gateway->scheduled);
    }

    public function test_a_pending_interval_change_can_be_taken_back(): void
    {
        $this->manager->revertIntervalChange($this->account);

        $this->assertSame(['sub_1'], $this->gateway->reverted);
    }

    private function fresh(): Account
    {
        return Account::query()->findOrFail($this->account->id);
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
            $this->fail('The action must be refused.');
        } catch (SubscriptionActionNotAvailable) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function setupSession(string $id, string $intent, string $customer = 'cus_1'): TestResponse
    {
        return $this->stripeEvent('checkout.session.completed', ['id' => $id, 'object' => 'checkout.session', 'mode' => 'setup', 'customer' => $customer, 'setup_intent' => $intent]);
    }
}
