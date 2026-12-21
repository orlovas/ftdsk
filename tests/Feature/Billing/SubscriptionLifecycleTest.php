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
 * Prenumeratos gyvavimas (D-485, D-267, docs/billing.md): neapmokėjimas, kliento atšaukimas, ginčas. Pirmas nesėkmingas
 * bandymas už sąskaitą kartą pratęsia plan_until 15 dienų; atšaukimas plan_until nejudina; ginčas ftdsk+ automatiškai
 * neišjungia. Stripe nekviečiamas; laikas sustabdytas.
 */
class SubscriptionLifecycleTest extends TestCase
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
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->account = $this->accountOf($this->signIn());
        $this->account->forceFill([
            'plan' => Plan::Plus,
            'plan_until' => Carbon::parse('2027-04-11 23:59:59', 'UTC'),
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

    public function test_the_handlers_are_registered_by_default(): void
    {
        foreach (['invoice.payment_failed', 'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'charge.dispute.created', 'charge.dispute.closed', 'charge.refunded'] as $type) {
            $this->assertArrayHasKey($type, (array) config('ftdsk.billing.webhook_handlers'), $type);
        }

        $this->assertSame(15, config('ftdsk.billing.grace_days'));
    }

    public function test_the_first_failed_attempt_of_a_renewal_extends_plan_until_by_fifteen_days_once(): void
    {
        $this->failed('in_2', attempt: 1, eventId: 'evt_a')->assertOk();
        $this->assertEquals(Carbon::parse('2027-04-26 23:59:59', 'UTC'), $this->fresh()->plan_until);

        $this->failed('in_2', attempt: 1, eventId: 'evt_b')->assertOk();
        $this->failed('in_2', attempt: 2, eventId: 'evt_c')->assertOk();
        $this->failed('in_2', attempt: 3, eventId: 'evt_d')->assertOk();

        $this->assertEquals(Carbon::parse('2027-04-26 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_a_failed_renewal_after_expire_plans_restores_plus_and_clears_raw_erase_date(): void
    {
        $this->artisan('ftdsk:expire-plans')->assertSuccessful();
        $this->assertSame(Plan::Free, $this->fresh()->plan);
        $this->assertNotNull($this->fresh()->raw_erase_after);

        $this->failed('in_grace', attempt: 1)->assertOk();

        $account = $this->fresh();
        $this->assertSame(Plan::Plus, $account->plan);
        $this->assertEquals(Carbon::parse('2027-04-26 23:59:59', 'UTC'), $account->plan_until);
        $this->assertNull($account->raw_erase_after);
    }

    public function test_a_failed_renewal_does_not_restore_plus_for_a_cancelled_or_detached_subscription(): void
    {
        $this->account->forceFill(['plan' => Plan::Free, 'subscription_cancel_at' => Carbon::now()])->save();
        $this->failed('in_cancelled', attempt: 1)->assertOk();
        $this->assertSame(Plan::Free, $this->fresh()->plan);
        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $this->fresh()->plan_until);

        $this->account->forceFill(['plan' => Plan::Free, 'subscription_cancel_at' => null, 'stripe_subscription_id' => null])->save();
        $this->failed('in_detached', attempt: 1)->assertOk();
        $this->assertSame(Plan::Free, $this->fresh()->plan);
        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $this->fresh()->plan_until);

        foreach (['canceled', 'incomplete_expired', 'unpaid', 'incomplete', 'paused', null] as $nonRenewingStatus) {
            $this->account = $this->fresh();
            $this->account->forceFill(['plan' => Plan::Free, 'subscription_cancel_at' => null, 'stripe_subscription_id' => 'sub_1', 'subscription_status' => $nonRenewingStatus])->save();
            $this->failed('in_'.($nonRenewingStatus ?? 'null'), attempt: 1)->assertOk();
            $this->assertSame(Plan::Free, $this->fresh()->plan, $nonRenewingStatus ?? 'null');
            $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $this->fresh()->plan_until, $nonRenewingStatus ?? 'null');
        }

        $this->account = $this->fresh();
        $this->account->forceFill(['plan' => Plan::Free, 'subscription_cancel_at' => null, 'stripe_subscription_id' => 'sub_1', 'subscription_status' => 'past_due'])->save();
        $this->failed('in_past_due', attempt: 1)->assertOk();
        $this->assertSame(Plan::Plus, $this->fresh()->plan);
        $this->assertEquals(Carbon::parse('2027-04-26 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_a_failed_first_payment_extends_nothing(): void
    {
        $this->failed('in_first', attempt: 1, reason: 'subscription_create')->assertOk();

        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_a_failed_payment_of_another_subscription_extends_nothing(): void
    {
        $this->failed('in_2', attempt: 1, subscription: 'sub_other')->assertOk();

        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_a_failed_payment_does_not_give_an_account_without_an_end_one(): void
    {
        $this->account->forceFill(['plan_until' => null])->save();

        $this->failed('in_2', attempt: 1)->assertOk();

        $this->assertNull($this->fresh()->plan_until);
    }

    public function test_a_deleted_subscription_after_non_payment_ends_the_plan_now_and_the_daily_command_moves_to_free(): void
    {
        $this->account->forceFill(['plan_until' => Carbon::parse('2027-04-26 23:59:59', 'UTC')])->save();

        $this->subscriptionEvent('customer.subscription.deleted', status: 'canceled', reason: 'payment_failed')->assertOk();

        $account = $this->fresh();
        $this->assertEquals(Carbon::now(), $account->plan_until);
        $this->assertNull($account->stripe_subscription_id);
        $this->assertSame('canceled', $account->subscription_status);

        $this->artisan('ftdsk:expire-plans')->assertSuccessful();

        $this->assertSame(Plan::Free, $this->fresh()->plan);
    }

    public function test_a_deleted_subscription_without_a_reason_and_without_a_client_cancel_counts_as_non_payment(): void
    {
        $this->account->forceFill(['plan_until' => Carbon::parse('2027-04-26 23:59:59', 'UTC')])->save();

        $this->subscriptionEvent('customer.subscription.deleted', status: 'canceled')->assertOk();

        $this->assertEquals(Carbon::now(), $this->fresh()->plan_until);
    }

    public function test_the_end_of_an_already_lapsed_plan_does_not_move_plan_until_forward(): void
    {
        $this->subscriptionEvent('customer.subscription.deleted', status: 'canceled', reason: 'payment_failed')->assertOk();

        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_a_late_update_of_an_ended_subscription_does_not_bring_it_back(): void
    {
        $this->subscriptionEvent('customer.subscription.deleted', status: 'canceled', reason: 'cancellation_requested')->assertOk();
        $this->assertNull($this->fresh()->stripe_subscription_id);

        $this->subscriptionEvent('customer.subscription.updated', status: 'canceled')->assertOk();

        $account = $this->fresh();
        $this->assertNull($account->stripe_subscription_id);
        $this->assertSame('canceled', $account->subscription_status);
    }

    public function test_the_client_cancel_marks_the_end_date_and_leaves_plan_until_alone(): void
    {
        $until = Carbon::parse('2027-05-11 23:59:59', 'UTC');
        $this->account->forceFill(['plan_until' => $until])->save();

        $this->subscriptionEvent('customer.subscription.updated', cancelAtPeriodEnd: true, cancelAt: $until->getTimestamp())->assertOk();

        $account = $this->fresh();
        $this->assertEquals($until, $account->subscription_cancel_at);
        $this->assertEquals($until, $account->plan_until);
        $this->assertSame('active', $account->subscription_status);
    }

    public function test_resuming_clears_the_cancel_mark(): void
    {
        $this->account->forceFill(['subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();

        $this->subscriptionEvent('customer.subscription.updated', cancelAtPeriodEnd: false)->assertOk();

        $this->assertNull($this->fresh()->subscription_cancel_at);
    }

    public function test_the_end_of_a_cancelled_subscription_does_not_touch_plan_until(): void
    {
        $until = Carbon::parse('2027-05-11 23:59:59', 'UTC');
        $this->account->forceFill(['plan_until' => $until, 'subscription_cancel_at' => $until])->save();

        $this->subscriptionEvent('customer.subscription.deleted', status: 'canceled', reason: 'cancellation_requested')->assertOk();

        $account = $this->fresh();
        $this->assertEquals($until, $account->plan_until);
        $this->assertNull($account->stripe_subscription_id);
        $this->assertNull($account->subscription_cancel_at);
        $this->assertNull($account->subscription_interval);
        $this->assertSame('canceled', $account->subscription_status);
    }

    public function test_a_client_cancel_reason_wins_even_if_the_update_event_has_not_arrived(): void
    {
        $until = Carbon::parse('2027-05-11 23:59:59', 'UTC');
        $this->account->forceFill(['plan_until' => $until])->save();

        $this->subscriptionEvent('customer.subscription.deleted', status: 'canceled', reason: 'cancellation_requested')->assertOk();

        $this->assertEquals($until, $this->fresh()->plan_until);
    }

    public function test_the_status_is_mirrored_and_a_new_account_gets_its_stripe_ids(): void
    {
        $this->account->forceFill(['stripe_customer_id' => null, 'stripe_subscription_id' => null, 'subscription_status' => null])->save();

        $this->subscriptionEvent('customer.subscription.created', status: 'trialing', metadataAccount: $this->account->id)->assertOk();

        $account = $this->fresh();
        $this->assertSame('trialing', $account->subscription_status);
        $this->assertSame('cus_1', $account->stripe_customer_id);
        $this->assertSame('sub_1', $account->stripe_subscription_id);
    }

    public function test_an_event_of_another_subscription_does_not_change_the_mirror(): void
    {
        $this->subscriptionEvent('customer.subscription.deleted', subscription: 'sub_other', status: 'canceled', reason: 'payment_failed')->assertOk();

        $account = $this->fresh();
        $this->assertSame('sub_1', $account->stripe_subscription_id);
        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $account->plan_until);
        $this->assertSame('active', $account->subscription_status);
    }

    public function test_an_opened_dispute_marks_the_account_cancels_at_period_end_and_warns_the_operator(): void
    {
        $this->gateway->chargeCustomers['ch_1'] = 'cus_1';
        $this->gateway->disputeStatuses['dp_1'] = 'needs_response';
        $this->gateway->subscriptionStatuses['sub_1'] = 'active';

        $this->dispute('charge.dispute.created', 'needs_response')->assertOk();

        $account = $this->fresh();
        $this->assertSame(['dp_1'], $this->gateway->disputeLookups);
        $this->assertSame(['revert:sub_1', 'cancel:sub_1:end'], $this->gateway->order);
        $this->assertSame([['sub_1', false]], $this->gateway->cancellations);
        $this->assertEquals(Carbon::now(), $account->payment_disputed_at);
        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $account->subscription_cancel_at);
        $this->assertSame(Plan::Plus, $account->plan);
        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $account->plan_until);

        $channel = $this->channel();
        $this->assertCount(1, $channel->messages);
        $this->assertStringContainsString('dp_1', $channel->messages[0]);
    }

    public function test_a_created_dispute_already_closed_in_stripe_does_not_mark_the_account_or_cancel(): void
    {
        $this->gateway->chargeCustomers['ch_1'] = 'cus_1';

        foreach (['won', 'warning_closed', 'prevented'] as $index => $closedStatus) {
            $disputeId = 'dp_closed_'.$index;
            $this->gateway->disputeStatuses[$disputeId] = $closedStatus;

            $this->stripeEvent('charge.dispute.created', [
                'id' => $disputeId, 'object' => 'dispute', 'charge' => 'ch_1',
                'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
            ], 'evt_closed_'.$index)->assertOk();
        }

        $account = $this->fresh();
        $this->assertNull($account->payment_disputed_at);
        $this->assertNull($account->subscription_cancel_at);
        $this->assertSame([], $this->gateway->cancellations);
        $this->assertSame([], $this->channel()->messages);
    }

    public function test_a_created_dispute_already_lost_in_stripe_follows_the_lost_path(): void
    {
        $this->gateway->chargeCustomers['ch_1'] = 'cus_1';
        $this->gateway->disputeStatuses['dp_lost_early'] = 'lost';
        $this->gateway->subscriptionStatuses['sub_1'] = 'active';
        $this->account->forceFill(['plan_until' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();

        $this->stripeEvent('charge.dispute.created', [
            'id' => 'dp_lost_early', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
        ])->assertOk();

        $account = $this->fresh();
        $this->assertSame(['revert:sub_1', 'cancel:sub_1:now'], $this->gateway->order);
        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        $this->assertEquals(Carbon::now(), $account->plan_until);
        $this->assertEquals(Carbon::now(), $account->payment_disputed_at);
        $this->assertNull($account->stripe_subscription_id);
        $this->assertNull($account->subscription_cancel_at);
        $this->assertNull($account->subscription_interval);
        $this->assertSame('canceled', $account->subscription_status);
        $this->assertCount(1, $this->channel()->messages);
        $this->assertStringContainsString('dp_lost_early', $this->channel()->messages[0]);
    }

    public function test_an_opened_dispute_skips_cancel_for_dead_or_incomplete_and_cancels_unpaid_immediately(): void
    {
        $this->gateway->chargeCustomers['ch_1'] = 'cus_1';

        foreach (['canceled', 'incomplete'] as $i => $subStatus) {
            $id = 'dp_skip_'.$i;
            $this->gateway->disputeStatuses[$id] = 'needs_response';
            $this->gateway->subscriptionStatuses['sub_1'] = $subStatus;

            $this->stripeEvent('charge.dispute.created', [
                'id' => $id, 'object' => 'dispute', 'charge' => 'ch_1',
                'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
            ], 'evt_skip_'.$i)->assertOk();
        }

        $this->assertNotNull($this->fresh()->payment_disputed_at);
        $this->assertSame([], $this->gateway->cancellations);
        $this->assertSame([], $this->gateway->reverted);

        // Kai Stripe negrąžina būsenos, naudojama įvykio būsena; unpaid atšaukiama iškart (nuimant Schedule).
        $this->gateway->subscriptionStatuses['sub_1'] = 'unpaid';
        $this->fresh()->forceFill(['payment_disputed_at' => null, 'subscription_cancel_at' => null])->save();
        $this->stripeEvent('charge.dispute.created', [
            'id' => 'dp_unpaid', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
        ], 'evt_unpaid')->assertOk();
        $this->assertSame(['revert:sub_1', 'cancel:sub_1:now'], $this->gateway->order);
        $this->assertEquals(Carbon::now(), $this->fresh()->subscription_cancel_at);

        // Jei subscription_cancel_at jau užpildyta, antrą kartą neatšaukiama, o ankstesnė payment_disputed_at išsaugoma.
        $earlier = Carbon::parse('2027-04-01 10:00:00', 'UTC');
        $this->fresh()->forceFill(['payment_disputed_at' => $earlier])->save();
        $this->gateway->order = [];
        $this->gateway->cancellations = [];
        $this->gateway->subscriptionStatuses['sub_1'] = 'active';
        $this->stripeEvent('charge.dispute.created', [
            'id' => 'dp_already_cancel', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
        ], 'evt_already_cancel')->assertOk();
        $this->assertSame([], $this->gateway->cancellations);
        $this->assertEquals($earlier, $this->fresh()->payment_disputed_at);

        // trialing ir past_due taip pat stabdomos laikotarpio pabaigoje.
        foreach (['trialing', 'past_due'] as $i => $subStatus) {
            $this->gateway->order = [];
            $this->gateway->subscriptionStatuses['sub_1'] = $subStatus;
            $this->fresh()->forceFill(['subscription_cancel_at' => null])->save();
            $this->stripeEvent('charge.dispute.created', [
                'id' => 'dp_sub_'.$i, 'object' => 'dispute', 'charge' => 'ch_1',
                'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
            ], 'evt_sub_'.$i)->assertOk();
            $this->assertSame(['revert:sub_1', 'cancel:sub_1:end'], $this->gateway->order);
        }

        // Jei plan_until null, subscription_cancel_at nustatoma į dabar.
        $this->fresh()->forceFill(['plan_until' => null, 'subscription_cancel_at' => null])->save();
        $this->stripeEvent('charge.dispute.created', [
            'id' => 'dp_no_until', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
        ], 'evt_no_until')->assertOk();
        $this->assertEquals(Carbon::now(), $this->fresh()->subscription_cancel_at);
    }

    public function test_lost_dispute_handles_already_dead_sub_missing_sub_and_missing_dispute_mark(): void
    {
        $this->gateway->chargeCustomers['ch_1'] = 'cus_1';
        $this->gateway->subscriptionStatuses['sub_1'] = 'canceled';
        $this->fresh()->forceFill([
            'plan_until' => Carbon::parse('2027-05-11 23:59:59', 'UTC'),
            'payment_disputed_at' => null,
            'subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC'),
        ])->save();

        $this->dispute('charge.dispute.closed', 'lost')->assertOk();

        $account = $this->fresh();
        $this->assertSame([], $this->gateway->cancellations);
        $this->assertSame([], $this->gateway->reverted);
        $this->assertEquals(Carbon::now(), $account->payment_disputed_at);
        $this->assertEquals(Carbon::now(), $account->plan_until);
        $this->assertNull($account->stripe_subscription_id);
        $this->assertNull($account->subscription_cancel_at);
        $this->assertNull($account->subscription_interval);
        $this->assertSame('canceled', $account->subscription_status);

        // Be prenumeratos: tik plan_until ir žyma (ankstesnė žyma išsaugoma).
        $earlier = Carbon::parse('2027-04-01 10:00:00', 'UTC');
        $this->fresh()->forceFill([
            'plan_until' => Carbon::parse('2027-05-11 23:59:59', 'UTC'),
            'payment_disputed_at' => $earlier,
            'stripe_subscription_id' => null,
        ])->save();

        $this->stripeEvent('charge.dispute.closed', [
            'id' => 'dp_lost_nosub', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'lost', 'amount' => 1990, 'currency' => 'eur',
        ], 'evt_lost_nosub')->assertOk();

        $this->assertEquals($earlier, $this->fresh()->payment_disputed_at);
        $this->assertEquals(Carbon::now(), $this->fresh()->plan_until);
    }

    public function test_an_opened_dispute_skips_cancel_when_subscription_is_already_dead_in_stripe(): void
    {
        $this->gateway->chargeCustomers['ch_1'] = 'cus_1';
        $this->gateway->disputeStatuses['dp_dead'] = 'needs_response';
        $this->gateway->subscriptionStatuses['sub_1'] = 'canceled';

        $this->stripeEvent('charge.dispute.created', [
            'id' => 'dp_dead', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
        ])->assertOk();

        $this->assertNotNull($this->fresh()->payment_disputed_at);
        $this->assertSame([], $this->gateway->cancellations);
    }

    public function test_the_account_is_found_by_the_charge_of_our_own_document_without_looking_up_the_charge_in_stripe(): void
    {
        $this->document('ch_known');
        $this->gateway->disputeStatuses['dp_1'] = 'needs_response';
        $this->gateway->subscriptionStatuses['sub_1'] = 'active';

        $this->dispute('charge.dispute.created', 'needs_response', charge: 'ch_known')->assertOk();

        $this->assertSame([], $this->gateway->chargeLookups);
        $this->assertNotNull($this->fresh()->payment_disputed_at);
    }

    public function test_a_won_or_warning_closed_dispute_clears_the_mark_and_keeps_period_end_cancellation(): void
    {
        $this->gateway->chargeCustomers['ch_1'] = 'cus_1';
        $cancelAt = Carbon::parse('2027-04-11 23:59:59', 'UTC');
        $this->account->forceFill(['payment_disputed_at' => Carbon::parse('2027-04-01 10:00:00'), 'subscription_cancel_at' => $cancelAt])->save();

        $this->dispute('charge.dispute.closed', 'won')->assertOk();

        $account = $this->fresh();
        $this->assertNull($account->payment_disputed_at);
        $this->assertEquals($cancelAt, $account->subscription_cancel_at);
        $this->assertEquals($cancelAt, $account->plan_until);

        $this->fresh()->forceFill(['payment_disputed_at' => Carbon::parse('2027-04-01 10:00:00')])->save();
        $this->stripeEvent('charge.dispute.closed', [
            'id' => 'dp_wc', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'warning_closed', 'amount' => 1990, 'currency' => 'eur',
        ])->assertOk();
        $this->assertNull($this->fresh()->payment_disputed_at);

        $this->fresh()->forceFill(['payment_disputed_at' => Carbon::parse('2027-04-01 10:00:00')])->save();
        $this->stripeEvent('charge.dispute.closed', [
            'id' => 'dp_prev', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'prevented', 'amount' => 1990, 'currency' => 'eur',
        ])->assertOk();
        $this->assertNull($this->fresh()->payment_disputed_at);

        $this->fresh()->forceFill(['payment_disputed_at' => Carbon::parse('2027-04-01 10:00:00')])->save();
        $this->stripeEvent('charge.dispute.closed', [
            'id' => 'dp_unknown_status', 'object' => 'dispute', 'charge' => 'ch_1',
            'status' => 'under_review', 'amount' => 1990, 'currency' => 'eur',
        ])->assertOk();
        $this->assertNotNull($this->fresh()->payment_disputed_at);
    }

    public function test_a_lost_dispute_cancels_immediately_and_follows_the_non_payment_path(): void
    {
        $this->gateway->chargeCustomers['ch_1'] = 'cus_1';
        $this->gateway->subscriptionStatuses['sub_1'] = 'active';
        $this->account->forceFill(['plan_until' => Carbon::parse('2027-05-11 23:59:59', 'UTC'), 'payment_disputed_at' => Carbon::parse('2027-04-01 10:00:00')])->save();

        $this->dispute('charge.dispute.closed', 'lost')->assertOk();

        $account = $this->fresh();
        $this->assertSame(['revert:sub_1', 'cancel:sub_1:now'], $this->gateway->order);
        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        $this->assertEquals(Carbon::now(), $account->plan_until);
        $this->assertNotNull($account->payment_disputed_at);
        $this->assertNull($account->stripe_subscription_id);
        $this->assertNull($account->subscription_cancel_at);
        $this->assertNull($account->subscription_interval);
        $this->assertSame('canceled', $account->subscription_status);
        $this->assertCount(1, $this->channel()->messages);
        $this->assertStringContainsString('dp_1', $this->channel()->messages[0]);
    }

    public function test_a_dispute_matches_a_basil_payment_intent_stored_on_the_document_without_looking_up_the_charge_in_stripe(): void
    {
        $this->document('pi_known');
        $this->gateway->disputeStatuses['dp_pi'] = 'needs_response';
        $this->gateway->subscriptionStatuses['sub_1'] = 'active';

        $this->stripeEvent('charge.dispute.created', [
            'id' => 'dp_pi', 'object' => 'dispute', 'charge' => 'ch_other', 'payment_intent' => 'pi_known',
            'status' => 'needs_response', 'amount' => 1990, 'currency' => 'eur',
        ])->assertOk();

        $this->assertSame([], $this->gateway->chargeLookups);
        $this->assertNotNull($this->fresh()->payment_disputed_at);
        $this->assertCount(1, $this->channel()->messages);
    }

    public function test_a_refund_event_alerts_the_operator_with_only_ids(): void
    {
        $this->stripeEvent('charge.refunded', [
            'id' => 'ch_ref_1',
            'object' => 'charge',
            'billing_details' => ['email' => 'secret@example.test'],
            'refunds' => ['data' => [['id' => 're_123', 'amount' => 1990]]],
        ])->assertOk();

        $messages = $this->channel()->messages;
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('re_123', $messages[0]);
        $this->assertStringContainsString('ch_ref_1', $messages[0]);
        $this->assertStringNotContainsString('secret@example.test', $messages[0]);
    }

    public function test_a_dispute_of_an_unknown_charge_only_warns_the_operator(): void
    {
        $this->dispute('charge.dispute.created', 'needs_response', charge: 'ch_unknown')->assertOk();

        $this->assertNull($this->fresh()->payment_disputed_at);
        $this->assertCount(1, $this->channel()->messages);
    }

    public function test_a_failing_stripe_lookup_makes_the_dispute_event_retry(): void
    {
        $this->gateway->fails = true;

        $this->dispute('charge.dispute.created', 'needs_response', charge: 'ch_unknown')->assertStatus(500);

        $this->assertNull($this->fresh()->payment_disputed_at);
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

    private function document(string $charge): void
    {
        $invoice = new Invoice;
        $invoice->forceFill([
            'kind' => 'invoice', 'series' => 'FTD', 'number' => 1, 'full_number' => 'FTD-000001', 'account_id' => $this->account->id,
            'issued_at' => Carbon::now(), 'service_from' => '2027-03-12', 'service_to' => '2027-04-11', 'interval' => 'month',
            'buyer_type' => 'person', 'buyer_name' => 'Vardas', 'buyer_country' => 'LT', 'buyer_email' => 'photo@example.test',
            'currency' => 'EUR', 'amount_net' => 1990, 'vat_rate_bp' => 0, 'vat_amount' => 0, 'amount_gross' => 1990,
            'stripe_invoice_id' => 'in_old', 'stripe_charge_id' => $charge,
        ])->save();
    }

    /**
     * @return TestResponse<Response>
     */
    private function failed(string $invoice, int $attempt, string $reason = 'subscription_cycle', string $subscription = 'sub_1', ?string $eventId = null): TestResponse
    {
        return $this->stripeEvent('invoice.payment_failed', [
            'id' => $invoice,
            'object' => 'invoice',
            'customer' => 'cus_1',
            'amount_due' => 1990,
            'currency' => 'eur',
            'billing_reason' => $reason,
            'attempt_count' => $attempt,
            'parent' => ['subscription_details' => ['subscription' => $subscription]],
            'lines' => ['data' => [['period' => [
                'start' => Carbon::parse('2027-04-11 23:59:59', 'UTC')->getTimestamp(),
                'end' => Carbon::parse('2027-05-11 23:59:59', 'UTC')->getTimestamp(),
            ]]]],
        ], $eventId);
    }

    /**
     * @return TestResponse<Response>
     */
    private function subscriptionEvent(string $type, string $subscription = 'sub_1', string $status = 'active', bool $cancelAtPeriodEnd = false, ?int $cancelAt = null, ?string $reason = null, ?string $metadataAccount = null): TestResponse
    {
        return $this->stripeEvent($type, [
            'id' => $subscription,
            'object' => 'subscription',
            'customer' => 'cus_1',
            'status' => $status,
            'cancel_at_period_end' => $cancelAtPeriodEnd,
            'cancel_at' => $cancelAt,
            'cancellation_details' => ['reason' => $reason],
            'metadata' => $metadataAccount === null ? [] : ['account_id' => $metadataAccount],
            'created' => Carbon::now()->subDays(30)->getTimestamp(),
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function dispute(string $type, string $status, string $charge = 'ch_1'): TestResponse
    {
        return $this->stripeEvent($type, ['id' => 'dp_1', 'object' => 'dispute', 'charge' => $charge, 'status' => $status, 'amount' => 1990, 'currency' => 'eur']);
    }
}
