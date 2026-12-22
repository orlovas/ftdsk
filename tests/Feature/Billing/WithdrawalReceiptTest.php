<?php

namespace Tests\Feature\Billing;

use App\Alerts\AlertChannel;
use App\Enums\ActorType;
use App\Enums\BuyerType;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Jobs\SendWithdrawalReceipt;
use App\Mail\WithdrawalReceived;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\BillingProfile;
use App\Services\ActionLog;
use App\Services\PaymentGateway;
use App\Support\FirstPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakePaymentGateway;
use Tests\Support\InvoiceFixtures;
use Tests\TestCase;

/**
 * Atsisakymo per 14 dienų patvirtinimas (D-503, Direktyvos 2011/83 11a str.): laiškas su pareiškimo turiniu, data ir laiku
 * išeina iškart, kad ir kaip baigtųsi grąžinimas. Pats atsisakymas – WithdrawalTest.
 */
class WithdrawalReceiptTest extends TestCase
{
    use RefreshDatabase;

    private const string PAID = '2027-04-12 09:00:00';

    private FakePaymentGateway $gateway;

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::PAID);
        config(['ftdsk.billing.enabled' => true]);
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->account->forceFill([
            'email' => 'ona@example.test', 'slug' => 'ona-foto', 'plan' => Plan::Plus, 'plan_until' => '2027-05-12 09:00:00',
            'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1',
            'subscription_interval' => 'month', 'subscription_status' => 'active',
        ])->save();
        $this->paid('sub_1', 'in_1');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[TestWith(['lt', 'Gavome tavo pareiškimą atsisakyti ftdsk+ sutarties', 'Pareiškimas: naudojuosi teise atsisakyti per 14 dienų ir atsisakau ftdsk+ prenumeratos sutarties'])]
    #[TestWith(['en', 'We have received your statement of withdrawal from the ftdsk+ contract', 'Statement: I am exercising my 14-day right of withdrawal'])]
    public function test_the_letter_repeats_the_statement_and_says_when_it_was_submitted(string $locale, string $subject, string $statement): void
    {
        $this->account->forceFill(['locale' => $locale])->save();
        Carbon::setTestNow('2027-04-17 09:30:07');

        $this->withdraw()->assertSessionHasNoErrors();

        $mail = $this->letter();
        $this->assertSame($locale, $mail->locale);
        $this->assertTrue($mail->hasTo('ona@example.test'));
        $mail->assertHasSubject($subject);
        $mail->assertSeeInText($statement);
        $mail->assertSeeInText('ona@example.test (ona-foto)');
        $mail->assertSeeInText('sub_1');
        $mail->assertSeeInText('2027-04-17 12:30:07 (Europe/Vilnius, UTC+03:00)');
    }

    public function test_the_statement_is_logged_with_the_subscription_and_without_personal_data(): void
    {
        $this->withdraw();

        $entry = ActionLogEntry::query()->where('action', LoggedAction::WithdrawalReceived->value)->sole();
        $this->assertSame([ActorType::System, null, 'account', $this->account->id, ['subscription' => 'sub_1'], null, null], [
            $entry->actor_type, $entry->actor_id, $entry->target_type, $entry->target_id, $entry->meta, $entry->ip, $entry->user_agent,
        ]);
        $this->assertEquals(Carbon::parse(self::PAID, 'UTC'), $entry->created_at);
        $this->assertSame([], $this->alerts());
    }

    public function test_the_log_takes_only_a_stripe_subscription_id(): void
    {
        foreach (['', 'Ona Onaitė', 'ona@example.test', 'cus_1', "sub_1\n", 'sub_1 Ona', 1] as $value) {
            $this->assertThrows(fn () => app(ActionLog::class)->cli(LoggedAction::WithdrawalReceived, null, ['subscription' => $value]), InvalidArgumentException::class);
        }

        $this->assertFalse(ActionLogEntry::query()->where('action', LoggedAction::WithdrawalReceived->value)->exists());
    }

    public function test_the_letter_goes_out_when_stripe_is_silent_and_a_second_try_does_not_write_another_time(): void
    {
        $this->gateway->fails = true;

        $this->withdraw()->assertSessionHasErrors(['gateway' => __('withdrawal.received_not_finished', ['email' => config('ftdsk.landing.contact_email')])]);

        $this->letter()->assertSeeInText('2027-04-12 12:00:00');
        $this->assertSame([], $this->gateway->withdrawalRefunds);
        $this->assertCount(1, $this->alerts());
        $this->assertStringContainsString($this->account->id.' (sub_1), submitted 2027-04-12 12:00:00 (Europe/Vilnius, UTC+03:00), is not finished', $this->alerts()[0]);
        $this->assertStringNotContainsString('ona@example.test', $this->alerts()[0]);

        // Antras paspaudimas per tą patį gedimą operatoriaus nebetrukdo.
        $this->withdraw();
        $this->assertCount(1, $this->alerts());

        $this->gateway->fails = false;
        $this->travel(3)->hours();
        $this->page()->assertSee($this->alreadyReceived('2027-04-12 12:00:00'))
            ->assertDontSee(__('withdrawal.sent_to', ['email' => 'ona@example.test']));
        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertCount(1, $this->gateway->withdrawalRefunds);
        $this->letter();
        $this->assertCount(1, $this->alerts());
    }

    public function test_an_undelivered_alert_is_sent_at_the_next_click(): void
    {
        $this->gateway->fails = true;
        $this->channel()->down = true;
        $this->withdraw();
        $this->assertSame([], $this->alerts());

        $this->channel()->down = false;
        $this->withdraw();
        $this->assertCount(1, $this->alerts());
    }

    public function test_a_statement_made_in_time_stays_visible_after_the_last_day(): void
    {
        Carbon::setTestNow('2027-04-26 20:50:00');
        $this->gateway->fails = true;
        $this->withdraw();

        $this->page()->assertSee($this->alreadyReceived('2027-04-26 23:50:00'))->assertDontSee(route('app.billing.withdraw'), false);

        // Kitą dieną teisės pagal laikrodį nebėra, bet pareiškimas pateiktas laiku.
        Carbon::setTestNow('2027-04-27 21:10:00');
        $this->gateway->fails = false;
        $this->page()->assertSee($this->alreadyReceived('2027-04-26 23:50:00'))->assertDontSee(route('app.billing.withdraw'), false);
        $this->withdraw()->assertSessionHasErrors('subscription');
        $this->letter();
        $this->assertCount(2, $this->alerts());
    }

    public function test_an_earlier_ordinary_cancellation_does_not_count_as_a_finished_withdrawal(): void
    {
        // Atšaukta bandymo laikotarpiu, o nurašymas aplenkė būseną: pinigai dar negrąžinti.
        $this->account->forceFill(['subscription_status' => 'trialing', 'subscription_cancel_at' => now()])->save();
        $this->travel(1)->hours();
        $this->gateway->fails = true;

        $this->withdraw();

        $this->assertCount(1, $this->alerts());
    }

    public function test_the_letter_goes_out_when_the_cancellation_fails_after_the_refund(): void
    {
        $this->gateway->cancelFails = true;

        $this->withdraw()->assertSessionHasErrors('gateway');

        $this->letter();
        $this->assertCount(1, $this->alerts());
    }

    public function test_any_other_failure_after_the_statement_is_reported_too(): void
    {
        Account::saving(fn () => throw new LogicException('Not a Stripe failure.'));

        $this->withdraw()->assertServerError();

        $this->letter();
        $this->assertCount(1, $this->alerts());
    }

    public function test_a_letter_that_could_not_be_sent_is_reported_to_the_operator(): void
    {
        $this->withdraw();

        Queue::pushed(SendWithdrawalReceipt::class)->sole()->failed();

        $this->assertCount(1, $this->alerts());
        $this->assertStringContainsString('receipt of account '.$this->account->id.' (sub_1) was not delivered', $this->alerts()[0]);
        $this->assertStringNotContainsString('ona@example.test', $this->alerts()[0]);
    }

    public function test_when_the_amount_changed_the_statement_is_already_received(): void
    {
        $this->travel(25)->hours();

        $this->withdraw(1990)->assertSessionHasErrors('subscription');
        $this->letter()->assertSeeInText('2027-04-13 13:00:00');
        $this->assertCount(1, $this->alerts());

        $this->travel(1)->minutes();
        $this->withdraw(1924)->assertSessionHasNoErrors();
        $this->letter();
    }

    public function test_before_the_first_payment_the_letter_goes_out_too(): void
    {
        $this->account->forceFill(['subscription_status' => 'trialing'])->save();
        unset($this->gateway->firstPayments['sub_1']);
        (new BillingProfile)->forceFill(['account_id' => $this->account->id, 'buyer_type' => BuyerType::Person, 'name' => 'Ona', 'country' => 'LT', 'terms_accepted_at' => self::PAID])->save();

        $this->withdraw()->assertSessionHasNoErrors();
        $this->withdraw()->assertSessionHasErrors('subscription');

        $this->assertSame([], $this->gateway->withdrawalRefunds);
        $this->letter();
    }

    public function test_withdrawing_from_a_later_subscription_gets_its_own_letter(): void
    {
        $this->withdraw();
        $this->travel(1)->days();
        $this->account->refresh()->forceFill(['plan' => Plan::Plus, 'plan_until' => '2027-05-13 09:00:00', 'stripe_subscription_id' => 'sub_2', 'subscription_status' => 'active', 'subscription_interval' => 'month'])->save();
        $this->paid('sub_2', 'in_2');

        $this->withdraw()->assertSessionHasNoErrors();

        $this->assertSame([['sub_1', '2027-04-12 12:00:00'], ['sub_2', '2027-04-13 12:00:00']], array_map(
            fn (WithdrawalReceived $mail): array => [$mail->subscriptionId, substr($mail->submittedAt, 0, 19)],
            $this->letters(),
        ));
    }

    public function test_without_the_right_there_is_no_letter(): void
    {
        Carbon::setTestNow('2027-05-01 09:00:00');

        $this->withdraw()->assertSessionHasErrors('subscription');

        $this->assertSame([], $this->letters());
        $this->assertFalse(ActionLogEntry::query()->where('action', LoggedAction::WithdrawalReceived->value)->exists());
        $this->assertSame([], $this->alerts());
    }

    /** Du žingsniai: paspaudus „Atsisakyti per 14 dienų“ dar nieko nevyksta, siunčia tik atskiras patvirtinimo mygtukas. */
    public function test_the_page_asks_for_a_separate_confirmation_and_says_where_the_letter_goes(): void
    {
        $this->page()->assertSeeInOrder([
            '<summary>'.__('billing.sub.withdraw').'</summary>',
            __('withdrawal.sent_to', ['email' => 'ona@example.test']),
            __('billing.sub.withdraw_confirm'),
        ], false);

        $this->assertSame([], $this->letters());
    }

    /**
     * @return TestResponse<Response>
     */
    private function page(): TestResponse
    {
        return $this->asDevice($this->device)->get(route('app.billing'))->assertOk();
    }

    /** Vienintelis laiškas: kiekviename teste per visus paspaudimus jis turi būti vienas. */
    private function letter(): WithdrawalReceived
    {
        $letters = $this->letters();
        $this->assertCount(1, $letters);

        return $letters[0];
    }

    /**
     * Eilė testuose netikra: jos užduotys įvykdomos čia.
     *
     * @return list<WithdrawalReceived>
     */
    private function letters(): array
    {
        Mail::fake();
        Queue::pushed(SendWithdrawalReceipt::class)->each(fn (SendWithdrawalReceipt $job) => $job->handle(app(ActionLog::class)));

        return array_values(Mail::sent(WithdrawalReceived::class)->all());
    }

    /**
     * @return list<string>
     */
    private function alerts(): array
    {
        return $this->channel()->messages;
    }

    private function channel(): FakeAlertChannel
    {
        $channel = app(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel;
    }

    private function alreadyReceived(string $at): string
    {
        return (string) __('withdrawal.already_received', ['at' => $at.' (Europe/Vilnius, UTC+03:00)', 'email' => config('ftdsk.landing.contact_email')]);
    }

    private function paid(string $subscription, string $invoice): void
    {
        $now = Carbon::now();
        InvoiceFixtures::invoice($this->account, ['service_from' => $now->format('Y-m-d'), 'service_to' => $now->copy()->addDays(30)->format('Y-m-d'), 'stripe_invoice_id' => $invoice, 'stripe_charge_id' => null, 'issued_at' => $now]);
        $this->gateway->firstPayments[$subscription] = new FirstPayment($invoice, 1990, $now->getTimestamp(), $now->getTimestamp(), $now->copy()->addDays(30)->getTimestamp());
    }

    /**
     * @return TestResponse<Response>
     */
    private function withdraw(?int $shown = null): TestResponse
    {
        return $this->asDevice($this->device)->post(route('app.billing.withdraw'), $shown === null ? [] : ['refund' => $shown]);
    }
}
