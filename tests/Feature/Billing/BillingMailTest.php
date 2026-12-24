<?php

namespace Tests\Feature\Billing;

use App\Enums\Plan;
use App\Jobs\SendBillingNotice;
use App\Jobs\SendPlanNotice;
use App\Mail\BillingNotice;
use App\Models\Account;
use App\Services\Billing\Renewal;
use App\Services\PaymentGateway;
use App\Services\PlanExpirer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakePaymentGateway;
use Tests\Support\SendsStripeEvents;
use Tests\TestCase;

/**
 * Laiškai apie mokėjimą (D-292, D-485, D-486): „mokėjimas nepavyko“ ir priminimas likus 30 dienų iki metinio pratęsimo, abu su
 * plan_until data. Mokantiems prenumeratoriams nesiunčiamas „ftdsk+ baigiasi“ (tarifas pratęsiamas pats). Tekstas – juodraštis (Q-055).
 */
class BillingMailTest extends TestCase
{
    use RefreshDatabase;
    use SendsStripeEvents;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-04-12 09:00:00');
        $this->useWebhookSecret();
        $this->app->instance(PaymentGateway::class, new FakePaymentGateway);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_first_failed_renewal_queues_one_letter_with_only_the_account_id(): void
    {
        Queue::fake();
        $account = $this->subscriber('mokantis', 'month', Carbon::parse('2027-04-11 23:59:59', 'UTC'));

        $this->failed(1, 'evt_a')->assertOk();
        $this->failed(1, 'evt_b')->assertOk();
        $this->failed(2, 'evt_c')->assertOk();

        Queue::assertPushed(SendBillingNotice::class, 1);
        Queue::assertPushed(SendBillingNotice::class, fn (SendBillingNotice $job): bool => $job->accountId === $account->id && $job->kind === 'payment_failed');
        $this->assertStringNotContainsString('example.com', serialize(new SendBillingNotice($account->id, 'payment_failed')));
    }

    public function test_the_failed_payment_letter_names_the_end_date_and_goes_to_the_saved_address(): void
    {
        Mail::fake();
        $account = $this->subscriber('mokantis', 'month', Carbon::parse('2027-04-26 23:59:59', 'UTC'));

        (new SendBillingNotice($account->id, 'payment_failed'))->handle(app(Renewal::class));

        Mail::assertSent(BillingNotice::class, function (BillingNotice $mail) use ($account): bool {
            $mail->assertHasSubject(__('billing.mail.payment_failed.subject'));
            $mail->assertSeeInText('2027-04-26');

            return $mail->hasTo((string) $account->email);
        });
    }

    public function test_the_renewal_letter_names_the_date(): void
    {
        Mail::fake();
        $account = $this->subscriber('metinis', 'year', Carbon::parse('2027-05-12 23:59:59', 'UTC'));

        (new SendBillingNotice($account->id, 'renewal'))->handle(app(Renewal::class));

        Mail::assertSent(BillingNotice::class, function (BillingNotice $mail): bool {
            $mail->assertHasSubject(__('billing.mail.renewal.subject'));
            $mail->assertSeeInText('2027-05-12');

            return true;
        });
    }

    public function test_no_letter_when_the_account_has_no_address_or_the_situation_changed(): void
    {
        Mail::fake();
        $noAddress = $this->subscriber('be-pasto', 'month', Carbon::parse('2027-04-26 23:59:59', 'UTC'));
        $noAddress->forceFill(['email' => null])->save();
        $ended = $this->subscriber('pasibaiges', 'month', Carbon::parse('2027-04-01 23:59:59', 'UTC'));
        $cancelled = $this->subscriber('atsaukes', 'year', Carbon::parse('2027-05-12 23:59:59', 'UTC'));
        $cancelled->forceFill(['subscription_cancel_at' => Carbon::parse('2027-05-12 23:59:59', 'UTC')])->save();

        (new SendBillingNotice($noAddress->id, 'payment_failed'))->handle(app(Renewal::class));
        (new SendBillingNotice($ended->id, 'payment_failed'))->handle(app(Renewal::class));
        (new SendBillingNotice($cancelled->id, 'renewal'))->handle(app(Renewal::class));
        (new SendBillingNotice('01JNOTEXISTINGACCOUNT00000', 'renewal'))->handle(app(Renewal::class));

        Mail::assertNothingSent();
    }

    public function test_a_paying_subscriber_gets_no_plan_ending_letter_but_a_yearly_one_gets_the_renewal_reminder_at_thirty_days(): void
    {
        Queue::fake();
        $this->subscriber('menesinis', 'month', Carbon::now()->addDays(7));
        $this->subscriber('menesinis-30', 'month', Carbon::now()->addDays(30));
        $yearly30 = $this->subscriber('metinis-30', 'year', Carbon::now()->addDays(30));
        $this->subscriber('metinis-7', 'year', Carbon::now()->addDays(7));

        $this->assertSame(1, app(PlanExpirer::class)->notify());
        $this->assertSame(0, app(PlanExpirer::class)->notify());

        Queue::assertNotPushed(SendPlanNotice::class);
        Queue::assertPushed(SendBillingNotice::class, 1);
        Queue::assertPushed(SendBillingNotice::class, fn (SendBillingNotice $job): bool => $job->accountId === $yearly30->id && $job->kind === 'renewal');
    }

    public function test_a_subscriber_whose_payment_failed_still_gets_the_plan_ending_letters(): void
    {
        Queue::fake();
        $failing = $this->subscriber('nepavyko', 'year', Carbon::now()->addDays(7));
        $failing->forceFill(['subscription_status' => 'past_due'])->save();

        $this->assertSame(1, app(PlanExpirer::class)->notify());

        Queue::assertPushed(SendPlanNotice::class, fn (SendPlanNotice $job): bool => $job->accountId === $failing->id && $job->days === 7);
        Queue::assertNotPushed(SendBillingNotice::class);
    }

    public function test_the_renewal_reminder_day_is_one_of_the_plan_notice_days(): void
    {
        $this->assertContains((int) config('ftdsk.billing.renewal_reminder_days'), array_map('intval', (array) config('ftdsk.plan.notice_days')));
    }

    public function test_a_subscriber_who_cancelled_still_gets_the_plan_ending_letters(): void
    {
        Queue::fake();
        $cancelled = $this->subscriber('atsaukes', 'year', Carbon::now()->addDays(7));
        $cancelled->forceFill(['subscription_cancel_at' => Carbon::now()->addDays(7)])->save();

        $this->assertSame(1, app(PlanExpirer::class)->notify());

        Queue::assertPushed(SendPlanNotice::class, fn (SendPlanNotice $job): bool => $job->accountId === $cancelled->id && $job->days === 7);
        Queue::assertNotPushed(SendBillingNotice::class);
    }

    public function test_the_billing_mail_texts_exist_in_lithuanian(): void
    {
        foreach (['payment_failed', 'renewal'] as $kind) {
            foreach (['subject', 'lead', 'how'] as $part) {
                $this->assertNotSame('billing.mail.'.$kind.'.'.$part, __('billing.mail.'.$kind.'.'.$part, ['date' => 'x']));
            }
        }
    }

    private function subscriber(string $slug, string $interval, Carbon $until): Account
    {
        $account = new Account(['plan' => Plan::Plus]);
        $account->slug = $slug;
        $account->email = $slug.'@example.com';
        $account->plan_until = $until;
        $account->stripe_customer_id = 'cus_'.$slug;
        $account->stripe_subscription_id = 'sub_'.$slug;
        $account->subscription_interval = $interval;
        $account->subscription_status = 'active';
        $account->save();

        return $account;
    }

    /**
     * @return TestResponse<Response>
     */
    private function failed(int $attempt, string $eventId): TestResponse
    {
        return $this->stripeEvent('invoice.payment_failed', [
            'id' => 'in_2',
            'object' => 'invoice',
            'customer' => 'cus_mokantis',
            'billing_reason' => 'subscription_cycle',
            'attempt_count' => $attempt,
            'parent' => ['subscription_details' => ['subscription' => 'sub_mokantis']],
            'lines' => ['data' => [['period' => [
                'start' => Carbon::parse('2027-04-11 23:59:59', 'UTC')->getTimestamp(),
                'end' => Carbon::parse('2027-05-11 23:59:59', 'UTC')->getTimestamp(),
            ]]]],
        ], $eventId);
    }
}
