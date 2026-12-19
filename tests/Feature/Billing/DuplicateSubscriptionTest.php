<?php

namespace Tests\Feature\Billing;

use App\Alerts\AlertChannel;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\Invoice;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakePaymentGateway;
use Tests\Support\SendsStripeEvents;
use Tests\TestCase;

/**
 * Antra prenumerata iš dviejų skirtukų (D-491): paliekama ankstesnė pagal Stripe `created`, pertekliaus atšaukiama iškart
 * (pinigai, jei nurašyti, grąžinami), operatoriui – žinutė, sąskaita už perteklių neišduodama. Stripe nekviečiamas.
 */
class DuplicateSubscriptionTest extends TestCase
{
    use RefreshDatabase;
    use SendsStripeEvents;

    private const string NOW = '2027-04-12 09:00:00';

    private Account $account;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        $this->useWebhookSecret();
        $this->gateway = new FakePaymentGateway;
        $this->gateway->subscriptionCreated['sub_1'] = Carbon::now()->subHour()->getTimestamp();
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->account = $this->accountOf($this->signIn());
        $this->account->forceFill([
            'plan' => Plan::Plus,
            'plan_until' => Carbon::parse('2027-05-11 23:59:59', 'UTC'),
            'stripe_customer_id' => 'cus_1',
            'stripe_subscription_id' => 'sub_1',
            'subscription_status' => 'active',
        ])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_later_subscription_is_cancelled_and_the_earlier_one_stays(): void
    {
        $this->subscription('sub_2', created: Carbon::now()->getTimestamp())->assertOk();

        $this->assertSame(['sub_2'], $this->gateway->cancelledDuplicates);
        $account = $this->fresh();
        $this->assertSame('sub_1', $account->stripe_subscription_id);
        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), $account->plan_until);
        $this->assertCount(1, $this->channel()->messages);
        $this->assertStringContainsString('sub_2', $this->channel()->messages[0]);
    }

    public function test_an_event_without_a_creation_time_cancels_and_refunds_nothing(): void
    {
        $this->stripeEvent('customer.subscription.created', [
            'id' => 'sub_2',
            'object' => 'subscription',
            'customer' => 'cus_1',
            'status' => 'trialing',
            'metadata' => ['account_id' => $this->account->id],
        ])->assertOk();

        $this->assertSame([], $this->gateway->cancelledDuplicates);
        $this->assertSame('sub_1', $this->fresh()->stripe_subscription_id);
        $this->assertSame([], $this->channel()->messages);
    }

    public function test_the_extra_subscription_is_refunded_when_it_was_charged_and_the_operator_is_told(): void
    {
        $this->gateway->chargedSubscriptions[] = 'sub_2';

        $this->subscription('sub_2', created: Carbon::now()->getTimestamp(), status: 'active')->assertOk();

        $this->assertSame(['sub_2'], $this->gateway->refundedDuplicates);
        $this->assertStringContainsString('grąžint', $this->channel()->messages[0]);
    }

    public function test_an_earlier_subscription_that_arrives_second_replaces_the_stored_one(): void
    {
        $this->account->forceFill(['stripe_subscription_id' => 'sub_late'])->save();
        $this->gateway->subscriptionCreated['sub_late'] = Carbon::now()->getTimestamp();

        $this->subscription('sub_2', created: Carbon::now()->subHour()->getTimestamp())->assertOk();

        $this->assertSame(['sub_late'], $this->gateway->cancelledDuplicates);
        $this->assertSame('sub_2', $this->fresh()->stripe_subscription_id);
        $this->assertStringContainsString('sąskait', $this->channel()->messages[0]);
    }

    public function test_the_same_creation_time_keeps_the_stored_subscription(): void
    {
        $this->subscription('sub_2', created: $this->gateway->subscriptionCreated['sub_1'])->assertOk();

        $this->assertSame(['sub_2'], $this->gateway->cancelledDuplicates);
        $this->assertSame('sub_1', $this->fresh()->stripe_subscription_id);
    }

    public function test_a_second_event_about_the_cancelled_extra_does_nothing_more(): void
    {
        $this->subscription('sub_2', created: Carbon::now()->getTimestamp())->assertOk();
        $this->subscription('sub_2', created: Carbon::now()->getTimestamp(), status: 'canceled')->assertOk();
        $this->stripeEvent('customer.subscription.deleted', ['id' => 'sub_2', 'object' => 'subscription', 'customer' => 'cus_1', 'status' => 'canceled', 'created' => Carbon::now()->getTimestamp()])->assertOk();

        $this->assertSame(['sub_2'], $this->gateway->cancelledDuplicates);
        $this->assertCount(1, $this->channel()->messages);
        $account = $this->fresh();
        $this->assertSame('sub_1', $account->stripe_subscription_id);
        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), $account->plan_until);
    }

    public function test_a_stripe_failure_makes_the_event_retry_and_changes_nothing(): void
    {
        $this->gateway->fails = true;

        $this->subscription('sub_2', created: Carbon::now()->getTimestamp())->assertStatus(500);

        $this->assertSame('sub_1', $this->fresh()->stripe_subscription_id);
        $this->assertSame([], $this->gateway->cancelledDuplicates);
    }

    public function test_the_paid_invoice_of_the_extra_issues_no_document_and_moves_nothing(): void
    {
        $this->subscription('sub_2', created: Carbon::now()->getTimestamp())->assertOk();

        $this->stripeEvent('invoice.paid', [
            'id' => 'in_extra', 'object' => 'invoice', 'customer' => 'cus_1', 'amount_paid' => 1990, 'currency' => 'eur', 'billing_reason' => 'subscription_create',
            'parent' => ['subscription_details' => ['subscription' => 'sub_2']],
            'lines' => ['data' => [['period' => ['start' => Carbon::now()->getTimestamp(), 'end' => Carbon::now()->addMonth()->getTimestamp()]]]],
        ])->assertOk();

        $this->assertSame(0, Invoice::query()->count());
        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_an_ended_other_subscription_is_not_a_duplicate(): void
    {
        $this->subscription('sub_old', created: Carbon::now()->subYear()->getTimestamp(), status: 'canceled')->assertOk();

        $this->assertSame([], $this->gateway->cancelledDuplicates);
        $this->assertSame([], $this->channel()->messages);
    }

    private function channel(): FakeAlertChannel
    {
        $channel = $this->app->make(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel;
    }

    private function fresh(): Account
    {
        return Account::query()->findOrFail($this->account->id);
    }

    /**
     * @return TestResponse<Response>
     */
    private function subscription(string $id, int $created, string $status = 'trialing'): TestResponse
    {
        return $this->stripeEvent('customer.subscription.created', [
            'id' => $id,
            'object' => 'subscription',
            'customer' => 'cus_1',
            'status' => $status,
            'created' => $created,
            'cancel_at_period_end' => false,
            'metadata' => ['account_id' => $this->account->id],
        ]);
    }
}
