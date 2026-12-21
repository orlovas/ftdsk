<?php

namespace Tests\Feature\Billing;

use App\Alerts\AlertChannel;
use App\Enums\BuyerType;
use App\Enums\InvoiceKind;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Services\PaymentGateway;
use App\Support\ChargeRefunds;
use App\Support\Euro;
use App\Support\FirstPayment;
use App\Support\Locales;
use App\Support\StripeRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakePaymentGateway;
use Tests\Support\InvoiceFixtures;
use Tests\Support\SendsStripeEvents;
use Tests\TestCase;

/**
 * Vartotojo atsisakymas per 14 dienų (D-463, D-490, ToS 12): kam galima, kas nutinka su prenumerata, planu ir
 * dokumentu. Stripe nekviečiamas; laikas sustabdytas.
 */
class WithdrawalTest extends TestCase
{
    use RefreshDatabase;
    use SendsStripeEvents;

    /** Nurašyta 2027-04-12 09:00 UTC (12:00 Vilniuje), laikotarpis – 30 dienų. */
    private const string PAID = '2027-04-12 09:00:00';

    private FakePaymentGateway $gateway;

    private string $device;

    private Account $account;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::PAID);
        config(['ftdsk.billing.enabled' => true, 'ftdsk.billing.prices' => ['month' => ['normal' => 'price_m'], 'year' => ['normal' => 'price_y']]]);
        $this->useWebhookSecret();
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->account->forceFill([
            'plan' => Plan::Plus, 'plan_until' => '2027-05-12 09:00:00',
            'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1',
            'subscription_interval' => 'month', 'subscription_status' => 'active',
        ])->save();
        $this->invoice = InvoiceFixtures::invoice($this->account, ['service_from' => '2027-04-12', 'service_to' => '2027-05-12', 'stripe_invoice_id' => 'in_1', 'stripe_charge_id' => null, 'issued_at' => self::PAID]);
        $this->gateway->firstPayments['sub_1'] = self::payment(1990, '2027-05-12 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------ atsisakymas

    public function test_a_person_gets_the_unused_days_back_and_ftdsk_plus_ends_now(): void
    {
        Carbon::setTestNow('2027-04-17 09:30:00');
        $this->page()->assertSee(__('billing.sub.withdraw'))
            ->assertSee(__('billing.sub.withdraw_refund', ['amount' => Euro::format(1659, 'lt'), 'date' => Carbon::parse('2027-04-26')->settings(['locale' => 'lt'])->isoFormat(Locales::dateFormat('lt'))]))
            ->assertSee(route('app.billing.withdraw'), false);

        $this->withdraw()->assertRedirect(route('app.billing'))->assertSessionHasNoErrors();

        $this->assertSame([['in_1', 1659, 'sub_1']], $this->gateway->withdrawalRefunds);
        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        $this->assertSame(['sub_1'], $this->gateway->reverted);
        $this->assertLessThan(array_search('cancel:sub_1:now', $this->gateway->order, true), array_search('refund:sub_1', $this->gateway->order, true));

        $account = $this->account->refresh();
        $this->assertEquals(Carbon::now(), $account->plan_until);
        $this->assertSame([null, 'canceled', null, null], [$account->stripe_subscription_id, $account->subscription_status, $account->subscription_cancel_at, $account->subscription_interval]);
        $this->travel(1)->seconds();
        $this->assertSame(Plan::Free, $account->effectivePlan());
        $this->page()->assertSee(__('billing.sub.done.withdrawn'))->assertDontSee(route('app.billing.withdraw'), false);

        // Toliau – įprastas kelias pasibaigus ftdsk+.
        $this->travel(1)->days();
        $this->artisan('ftdsk:expire-plans')->assertSuccessful();
        $this->assertSame(Plan::Free, $this->account->refresh()->plan);
    }

    public function test_the_refund_event_then_issues_the_credit_note_and_changes_nothing_else(): void
    {
        Carbon::setTestNow('2027-04-17 09:30:00');
        $this->withdraw();
        $until = $this->account->refresh()->plan_until;

        $this->travel(5)->minutes();
        $this->refundEvent(1659)->assertOk();
        $this->refundEvent(1659)->assertOk();
        $this->stripeEvent('customer.subscription.deleted', ['id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_1', 'status' => 'canceled', 'cancellation_details' => ['reason' => 'cancellation_requested']])->assertOk();

        $credit = Invoice::query()->where('kind', InvoiceKind::CreditNote)->sole();
        $this->assertSame([$this->invoice->id, 1659], [$credit->credits_invoice_id, $credit->amount_gross]);
        $this->assertEquals($until, $this->account->refresh()->plan_until);
        $this->assertNull($this->account->stripe_subscription_id);
        $this->assertCount(1, $this->gateway->cancellations);
    }

    public function test_a_subscription_already_cancelled_at_the_period_end_can_still_be_withdrawn(): void
    {
        $this->account->forceFill(['subscription_cancel_at' => '2027-05-12 09:00:00'])->save();

        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertSame([['in_1', 1990, 'sub_1']], $this->gateway->withdrawalRefunds);
    }

    public function test_a_second_click_refunds_nothing_more(): void
    {
        $this->withdraw();
        $this->withdraw()->assertSessionHasErrors('subscription');

        $this->assertCount(1, $this->gateway->withdrawalRefunds);
    }

    // ------------------------------------------------------------ prieš pirmą mokėjimą

    public function test_before_the_first_payment_it_is_a_free_cancellation_without_documents(): void
    {
        $this->trialing(BuyerType::Person);
        $this->page()->assertSee(__('billing.sub.withdraw_free'));

        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertSame([], $this->gateway->withdrawalRefunds);
        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        // Nemokamas laikotarpis lieka iki savo pabaigos.
        $this->assertEquals(Carbon::parse('2027-05-12 09:00:00', 'UTC'), $this->account->refresh()->plan_until);
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_before_the_first_payment_a_company_and_an_old_agreement_have_no_button(): void
    {
        $this->trialing(BuyerType::Company);
        $this->assertNoWithdrawal();

        $this->trialing(BuyerType::Person);
        Carbon::setTestNow('2027-04-27 09:00:00');
        $this->assertNoWithdrawal();
    }

    public function test_a_charge_that_our_account_does_not_know_yet_is_refunded_not_treated_as_a_free_cancellation(): void
    {
        // Nurašyta, invoice.paid apdorotas, o customer.subscription.updated vėluoja: būsena dar trialing.
        $this->trialing(BuyerType::Person);
        $this->gateway->firstPayments['sub_1'] = self::payment(1990, '2027-05-12 09:00:00');

        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertSame([['in_1', 1990, 'sub_1']], $this->gateway->withdrawalRefunds);
        $this->assertEquals(Carbon::now(), $this->account->refresh()->plan_until);
    }

    public function test_a_charge_without_our_invoice_yet_waits_instead_of_a_free_cancellation(): void
    {
        $this->trialing(BuyerType::Person);
        $this->gateway->firstPayments['sub_1'] = new FirstPayment('in_9', 1990, Carbon::now()->getTimestamp(), Carbon::now()->getTimestamp(), Carbon::now()->addDays(30)->getTimestamp());

        $this->assertNoWithdrawal();
    }

    public function test_a_subscription_that_is_active_before_its_first_payment_is_cancelled_free(): void
    {
        // Pirkta likus mažiau nei dviem paroms (D-483): Stripe rodo active, bet dar nieko nenurašė.
        $this->trialing(BuyerType::Person);
        $this->account->forceFill(['subscription_status' => 'active'])->save();
        $this->page()->assertSee(__('billing.sub.withdraw_free'));

        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertSame([], $this->gateway->withdrawalRefunds);
        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        $this->assertEquals(Carbon::parse('2027-05-12 09:00:00', 'UTC'), $this->account->refresh()->plan_until);
        // Kol customer.subscription.deleted negautas, tęsti nėra ko: Stripe pusėje jau atšaukta.
        $this->page()->assertDontSee(route('app.billing.withdraw'), false)->assertDontSee(route('app.billing.resume'), false);
    }

    public function test_when_the_first_charge_failed_the_withdrawal_stops_the_attempts_and_the_grace_period(): void
    {
        $this->trialing(BuyerType::Person);
        $this->account->forceFill(['subscription_status' => 'past_due'])->save();

        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        $this->assertEquals(Carbon::now(), $this->account->refresh()->plan_until);
        $this->assertNull($this->account->stripe_subscription_id);
    }

    public function test_the_last_day_before_the_first_payment_is_whole_in_vilnius(): void
    {
        $this->trialing(BuyerType::Person);
        // Sutikta 2027-04-13 01:30 Vilniuje: galima iki 27-osios pabaigos.
        BillingProfile::query()->findOrFail($this->account->id)->forceFill(['terms_accepted_at' => '2027-04-12 22:30:00'])->save();

        Carbon::setTestNow('2027-04-27 20:59:00');
        $this->page()->assertSee(__('billing.sub.withdraw_free'));
        Carbon::setTestNow('2027-04-27 21:00:00');
        $this->assertNoWithdrawal();
    }

    // ------------------------------------------------------------ jau grąžinta dalis ir pasikeitusi suma

    public function test_a_partial_refund_by_the_operator_is_taken_off_and_does_not_take_the_right_away(): void
    {
        $this->credited(500);

        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertSame([['in_1', 1490, 'sub_1']], $this->gateway->withdrawalRefunds);
    }

    public function test_a_smaller_amount_than_the_one_shown_is_not_refunded_silently(): void
    {
        $this->page()->assertSee('name="refund" value="1990"', false);
        $this->travel(25)->hours();

        $this->withdraw(1990)->assertSessionHasErrors(['subscription' => __('billing.sub.error.amount_changed')]);
        $this->assertSame([], $this->gateway->withdrawalRefunds);
        $this->assertSame([], $this->gateway->cancellations);

        $this->withdraw(1924)->assertSessionHasNoErrors();
        $this->assertSame([['in_1', 1924, 'sub_1']], $this->gateway->withdrawalRefunds);
    }

    // ------------------------------------------------------------ kam negalima

    public function test_a_company_has_no_right_even_after_changing_the_profile_to_a_person(): void
    {
        $this->reissue(['buyer_type' => 'company']);
        $this->profile(BuyerType::Person);

        $this->assertNoWithdrawal();
    }

    public function test_a_renewal_gives_no_new_fourteen_days(): void
    {
        Carbon::setTestNow('2027-05-12 10:00:00');
        $this->account->forceFill(['plan_until' => '2027-06-11 09:00:00'])->save();
        InvoiceFixtures::invoice($this->account, ['stripe_invoice_id' => 'in_2', 'issued_at' => Carbon::now()]);

        $this->assertNoWithdrawal();
    }

    public function test_after_the_term_there_is_no_button_and_stripe_is_not_asked(): void
    {
        Carbon::setTestNow('2027-04-26 21:00:00');
        $this->assertNoWithdrawal();

        Carbon::setTestNow('2027-05-01 09:00:00');
        $this->gateway->order = [];
        $this->assertNoWithdrawal();
        $this->assertNotContains('firstPayment:sub_1', $this->gateway->order);
    }

    public function test_a_disputed_payment_a_fully_credited_invoice_and_no_subscription_have_no_button(): void
    {
        $this->account->forceFill(['payment_disputed_at' => now()])->save();
        $this->assertNoWithdrawal();

        $this->account->forceFill(['payment_disputed_at' => null])->save();
        $this->credited(1990);
        $this->assertNoWithdrawal();

        $this->account->forceFill(['stripe_subscription_id' => null, 'subscription_status' => 'canceled'])->save();
        $this->assertNoWithdrawal();
    }

    public function test_the_action_is_behind_the_billing_flag_and_sign_in(): void
    {
        $this->asNewBrowser()->post(route('app.billing.withdraw'))->assertUnauthorized();

        config(['ftdsk.billing.enabled' => false]);
        $this->withdraw()->assertNotFound();
        $this->assertSame([], $this->gateway->withdrawalRefunds);
    }

    // ------------------------------------------------------------ gedimai

    public function test_when_stripe_does_not_answer_nothing_changes_and_the_page_still_opens(): void
    {
        $this->gateway->fails = true;

        // Teisė gali būti: netylime, nurodome kitą kelią (ToS 12.1).
        $this->page()->assertDontSee(route('app.billing.withdraw'), false)->assertSee(__('billing.sub.withdraw_unknown', ['email' => config('ftdsk.landing.contact_email')]));
        $this->withdraw()->assertSessionHasErrors('gateway');

        $this->assertSame('sub_1', $this->account->refresh()->stripe_subscription_id);
        $this->assertEquals(Carbon::parse('2027-05-12 09:00:00', 'UTC'), $this->account->plan_until);
    }

    public function test_when_the_cancellation_fails_after_the_refund_the_event_finishes_the_withdrawal(): void
    {
        $this->gateway->cancelFails = true;
        $this->withdraw()->assertSessionHasErrors('gateway');
        $this->assertCount(1, $this->gateway->withdrawalRefunds);
        $this->assertSame('sub_1', $this->account->refresh()->stripe_subscription_id);

        $this->gateway->cancelFails = false;
        $this->refundEvent(1990)->assertOk();

        $this->assertSame([['sub_1', true]], $this->gateway->cancellations);
        $this->assertNull($this->account->refresh()->stripe_subscription_id);
        $this->assertEquals(Carbon::now(), $this->account->plan_until);
        $this->assertSame(1, Invoice::query()->where('kind', InvoiceKind::CreditNote)->count());
    }

    public function test_the_refund_event_ends_the_plan_even_when_the_deleted_event_came_first(): void
    {
        $this->interruptedAfterCancel();

        $this->refundEvent(1990)->assertOk();

        $this->assertEquals(Carbon::now(), $this->account->refresh()->plan_until);
        $this->assertStringContainsString('ftdsk+ baigtas', $this->channel()->messages[0]);
    }

    public function test_a_new_subscription_is_not_closed_by_the_refund_of_the_old_one(): void
    {
        $this->interruptedAfterCancel();
        $this->account->forceFill(['stripe_subscription_id' => 'sub_2', 'subscription_status' => 'active'])->save();

        $this->refundEvent(1990)->assertOk();

        $this->assertSame('sub_2', $this->account->refresh()->stripe_subscription_id);
        $this->assertEquals(Carbon::parse('2027-05-12 09:00:00', 'UTC'), $this->account->plan_until);
        $this->assertSame([], $this->gateway->cancellations);
        $this->assertStringContainsString('plan_until neliestas', $this->channel()->messages[0]);
    }

    #[TestWith(['2027-12-31 23:59:59'])]
    #[TestWith(['2027-05-17 09:00:00'])]
    public function test_a_late_refund_event_does_not_end_a_plan_given_after_the_withdrawal(string $until): void
    {
        // Sutarta ranka arba naujas pirkimas, kurio invoice.paid aplenkė customer.subscription.created (id dar tuščias).
        $this->withdraw();
        $this->account->refresh()->forceFill(['plan' => Plan::Plus, 'plan_until' => $until])->save();

        $this->refundEvent(1990)->assertOk();

        $this->assertEquals(Carbon::parse($until, 'UTC'), $this->account->refresh()->plan_until);
        $this->assertSame(1, Invoice::query()->where('kind', InvoiceKind::CreditNote)->count());
    }

    public function test_a_late_active_event_does_not_bring_the_withdrawn_subscription_back(): void
    {
        $this->withdraw();
        $this->gateway->subscriptionStatuses['sub_1'] = 'canceled';

        $this->subscriptionEvent('sub_1');
        $this->assertNull($this->account->refresh()->stripe_subscription_id);

        // Naujas pirkimas po atsisakymo prisiriša kaip įprastai.
        $this->gateway->subscriptionStatuses['sub_2'] = 'active';
        $this->subscriptionEvent('sub_2');
        $this->assertSame('sub_2', $this->account->refresh()->stripe_subscription_id);
    }

    public function test_after_a_failed_cancellation_a_second_try_does_not_refund_twice(): void
    {
        $this->gateway->cancelFails = true;
        $this->withdraw();
        $this->gateway->cancelFails = false;

        // Kitą dieną suma jau būtų kita, bet pinigai grąžinti vieną kartą.
        $this->travel(2)->days();
        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertSame([['in_1', 1990, 'sub_1']], $this->gateway->withdrawalRefunds);
        $this->assertNull($this->account->refresh()->stripe_subscription_id);
    }

    public function test_an_ordinary_refund_does_not_end_the_plan(): void
    {
        $this->gateway->chargeRefunds['ch_1'] = new ChargeRefunds('in_1', [new StripeRefund('re_1', 500)]);
        $this->stripeEvent('charge.refunded', ['id' => 'ch_1', 'object' => 'charge'])->assertOk();

        $this->assertSame('sub_1', $this->account->refresh()->stripe_subscription_id);
        $this->assertSame([], $this->gateway->cancellations);
    }

    // ------------------------------------------------------------ pagalbininkai

    private static function payment(int $cents, string $end): FirstPayment
    {
        $paid = Carbon::parse(self::PAID, 'UTC')->getTimestamp();

        return new FirstPayment('in_1', $cents, $paid, $paid, Carbon::parse($end, 'UTC')->getTimestamp());
    }

    private function trialing(BuyerType $type): void
    {
        $this->account->forceFill(['subscription_status' => 'trialing', 'subscription_cancel_at' => null])->save();
        unset($this->gateway->firstPayments['sub_1']);
        $this->profile($type);
    }

    private function profile(BuyerType $type): void
    {
        (BillingProfile::query()->find($this->account->id) ?? new BillingProfile)
            ->forceFill(['account_id' => $this->account->id, 'buyer_type' => $type, 'name' => 'Ona', 'country' => 'LT', 'terms_accepted_at' => self::PAID])->save();
    }

    /**
     * Naujausia paskyros sąskaita – kitokia: išduotos pakeisti negalima.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function reissue(array $overrides): void
    {
        $this->gateway->firstPayments['sub_1'] = new FirstPayment('in_1', 1990, Carbon::now()->getTimestamp(), Carbon::now()->getTimestamp(), Carbon::now()->addDays(30)->getTimestamp());
        $latest = InvoiceFixtures::invoice($this->account, $overrides + ['issued_at' => Carbon::now()->addSecond()]);

        if (! isset($overrides['stripe_invoice_id'])) {
            $this->gateway->firstPayments['sub_1'] = new FirstPayment((string) $latest->stripe_invoice_id, 1990, Carbon::now()->getTimestamp(), Carbon::now()->getTimestamp(), Carbon::now()->addDays(30)->getTimestamp());
        }
    }

    private function assertNoWithdrawal(): void
    {
        $this->page()->assertDontSee(route('app.billing.withdraw'), false);
        $this->withdraw()->assertSessionHasErrors('subscription');
        $this->assertSame([], $this->gateway->withdrawalRefunds);
        $this->assertSame([], $this->gateway->cancellations);
    }

    /**
     * @return TestResponse<Response>
     */
    private function page(): TestResponse
    {
        return $this->asDevice($this->device)->get(route('app.billing'))->assertOk();
    }

    /**
     * @return TestResponse<Response>
     */
    private function withdraw(?int $shown = null): TestResponse
    {
        return $this->asDevice($this->device)->post(route('app.billing.withdraw'), $shown === null ? [] : ['refund' => $shown]);
    }

    private function credited(int $cents): void
    {
        InvoiceFixtures::invoice($this->account, ['kind' => 'credit_note', 'series' => 'FTDK', 'full_number' => 'FTDK-1', 'credits_invoice_id' => $this->invoice->id, 'stripe_invoice_id' => null, 'stripe_refund_id' => 're_0', 'amount_net' => $cents, 'amount_gross' => $cents, 'issued_at' => self::PAID]);
    }

    /** Grąžinta ir Stripe pusėje atšaukta, bet mūsų transakcija neįrašyta, o customer.subscription.deleted aplenkė charge.refunded. */
    private function interruptedAfterCancel(): void
    {
        $this->stripeEvent('customer.subscription.deleted', ['id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_1', 'status' => 'canceled', 'cancellation_details' => ['reason' => 'cancellation_requested']])->assertOk();
        $this->assertEquals(Carbon::parse('2027-05-12 09:00:00', 'UTC'), $this->account->refresh()->plan_until);
    }

    private function subscriptionEvent(string $id): void
    {
        $this->stripeEvent('customer.subscription.updated', ['id' => $id, 'object' => 'subscription', 'customer' => 'cus_1', 'status' => 'active'])->assertOk();
    }

    private function channel(): FakeAlertChannel
    {
        $channel = app(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel;
    }

    /**
     * @return TestResponse<Response>
     */
    private function refundEvent(int $cents): TestResponse
    {
        $this->gateway->chargeRefunds['ch_1'] = new ChargeRefunds('in_1', [new StripeRefund('re_1', $cents, 'EUR', 'sub_1')]);

        return $this->stripeEvent('charge.refunded', ['id' => 'ch_1', 'object' => 'charge']);
    }
}
