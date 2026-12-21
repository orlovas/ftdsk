<?php

namespace Tests\Feature\Billing;

use App\Enums\Plan;
use App\Models\Account;
use App\Services\PaymentGateway;
use App\Support\Euro;
use App\Support\Locales;
use App\Support\SubscriptionDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

/**
 * Prenumeratos kabinetas /app/billing (billing-cabinet): dabartinis planas, pabaiga, kita kaina, atšaukimas ir atnaujinimas,
 * kortelės keitimas, mėnuo ↔ metai. Už vėliavos FTDSK_BILLING_ENABLED (D-492). Stripe – netikras šliuzas.
 */
class BillingCabinetTest extends TestCase
{
    use RefreshDatabase;

    private FakePaymentGateway $gateway;

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-04-12 09:00:00');
        config([
            'ftdsk.billing.enabled' => true,
            'ftdsk.billing.prices' => [
                'month' => ['normal' => 'price_m', 'invited' => 'price_m_inv'],
                'year' => ['normal' => 'price_y', 'invited' => 'price_y_inv'],
            ],
        ]);
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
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

    public function test_the_next_charge_is_the_price_the_account_really_pays(): void
    {
        $this->gateway->details['sub_1'] = new SubscriptionDetails('visa', '4242', null, null, 1490);

        $page = $this->asDevice($this->device)->get(route('app.billing'))->assertOk();

        $page->assertSee(Euro::format(1490, 'lt'));
        $page->assertDontSee(Euro::format(1990, 'lt'));
    }

    public function test_an_unpaid_subscription_can_be_cancelled_and_shows_no_next_charge(): void
    {
        $this->account->forceFill(['subscription_status' => 'unpaid'])->save();

        $page = $this->asDevice($this->device)->get(route('app.billing'))->assertOk();

        $page->assertSee(route('app.billing.cancel'), false);
        $page->assertDontSee(Euro::format(1990, 'lt'));
    }

    public function test_a_disputed_cancelled_subscription_hides_resume_and_explains_why(): void
    {
        $this->account->forceFill([
            'subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC'),
            'payment_disputed_at' => Carbon::now(),
        ])->save();

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertSee(__('billing.disputed'))
            ->assertDontSee(route('app.billing.resume'), false);
    }

    public function test_the_page_shows_the_plan_the_end_the_next_charge_and_the_card(): void
    {
        $this->gateway->details['sub_1'] = new SubscriptionDetails('visa', '4242');

        $page = $this->asDevice($this->device)->get(route('app.billing'))->assertOk();

        $page->assertSee(__('billing.sub.plan.month'));
        $page->assertSee($this->date('2027-05-11 23:59:59'));
        $page->assertSee(Euro::format(1990, 'lt'));
        $page->assertSee('4242');
        $page->assertSee(route('app.billing.cancel'), false);
        $page->assertSee(route('app.billing.card'), false);
        $page->assertSee(route('app.billing.interval'), false);
        $page->assertDontSee(route('app.billing.resume'), false);
    }

    public function test_the_yearly_plan_shows_the_yearly_price_and_offers_the_monthly_switch(): void
    {
        $this->account->forceFill(['subscription_interval' => 'year'])->save();

        $page = $this->asDevice($this->device)->get(route('app.billing'))->assertOk();

        $page->assertSee(Euro::format(19900, 'lt'));
        $page->assertSee('value="month"', false);
    }

    public function test_a_cancelled_subscription_says_when_it_ends_and_offers_to_resume(): void
    {
        $this->account->forceFill(['subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();

        $page = $this->asDevice($this->device)->get(route('app.billing'))->assertOk();

        $page->assertSee(__('billing.sub.cancelled', ['date' => $this->date('2027-05-11 23:59:59')]));
        $page->assertSee(route('app.billing.resume'), false);
        $page->assertDontSee(route('app.billing.cancel'), false);
        $page->assertDontSee(__('billing.sub.next', ['amount' => Euro::format(1990, 'lt'), 'date' => $this->date('2027-05-11 23:59:59')]), false);
    }

    public function test_a_pending_interval_change_is_shown_with_its_date_and_can_be_taken_back(): void
    {
        $this->gateway->details['sub_1'] = new SubscriptionDetails(null, null, 'price_y', Carbon::parse('2027-05-12 00:00:00', 'UTC')->getTimestamp(), null, 15900);

        $page = $this->asDevice($this->device)->get(route('app.billing'))->assertOk();

        $page->assertSee($this->date('2027-05-12 00:00:00'));
        $page->assertSee(Euro::format(15900, 'lt'));
        $page->assertSee(route('app.billing.interval.revert'), false);
    }

    public function test_a_cancelled_unpaid_subscription_does_not_offer_resume(): void
    {
        $this->account->forceFill(['subscription_status' => 'unpaid', 'subscription_cancel_at' => Carbon::now()])->save();

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertDontSee(route('app.billing.resume'), false);
    }

    public function test_an_incomplete_subscription_shows_waiting_text_instead_of_active(): void
    {
        $this->account->forceFill(['subscription_status' => 'incomplete'])->save();

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertSee(__('billing.incomplete'))
            ->assertDontSee(__('billing.subscribed'));
    }

    public function test_every_subscription_action_route_is_rate_limited(): void
    {
        foreach (['app.billing.cancel', 'app.billing.resume', 'app.billing.interval', 'app.billing.interval.revert'] as $name) {
            config(['ftdsk.rate_limits.billing_checkout_per_minute' => 1]);
            $this->app->make('cache')->flush();

            $first = $this->asDevice($this->device)->post(route($name));
            $this->assertNotSame(429, $first->getStatusCode(), $name);
            $this->asDevice($this->device)->post(route($name))->assertStatus(429);
        }
    }

    public function test_the_page_still_opens_when_stripe_does_not_answer(): void
    {
        $this->gateway->fails = true;

        $this->asDevice($this->device)->get(route('app.billing'))->assertOk()->assertSee(route('app.billing.cancel'), false);
    }

    public function test_cancel_calls_stripe_once_and_the_page_confirms_it(): void
    {
        $this->asDevice($this->device)->post(route('app.billing.cancel'))->assertRedirect(route('app.billing'));

        $this->assertSame([['sub_1', false]], $this->gateway->cancellations);
        $this->asDevice($this->device)->get(route('app.billing'))->assertSee(__('billing.sub.cancelled', ['date' => $this->date('2027-05-11 23:59:59')]));
        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), Account::query()->findOrFail($this->account->id)->plan_until);
    }

    public function test_cancel_again_is_refused_without_calling_stripe(): void
    {
        $this->account->forceFill(['subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();

        $this->asDevice($this->device)->post(route('app.billing.cancel'))->assertRedirect(route('app.billing'))->assertSessionHasErrors('subscription');

        $this->assertSame([], $this->gateway->cancellations);
    }

    public function test_resume_calls_stripe_and_clears_the_mark(): void
    {
        $this->account->forceFill(['subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();

        $this->asDevice($this->device)->post(route('app.billing.resume'))->assertRedirect(route('app.billing'));

        $this->assertSame(['sub_1'], $this->gateway->resumed);
        $this->assertNull(Account::query()->findOrFail($this->account->id)->subscription_cancel_at);
    }

    public function test_the_card_button_sends_the_browser_to_stripe_setup(): void
    {
        $this->asDevice($this->device)->post(route('app.billing.card'))->assertRedirect(FakePaymentGateway::URL);

        $request = $this->gateway->cardSessions[0];
        $this->assertSame(route('app.billing', ['card' => 'sent']), $request->successUrl);
        $this->assertSame(route('app.billing'), $request->cancelUrl);
    }

    public function test_the_card_return_page_says_the_card_is_being_updated(): void
    {
        $this->asDevice($this->device)->get(route('app.billing', ['card' => 'sent']))->assertOk()->assertSee(__('billing.sub.card_sent'));
    }

    public function test_the_interval_change_is_scheduled_and_a_bad_value_is_refused(): void
    {
        $this->asDevice($this->device)->post(route('app.billing.interval'), ['interval' => 'year'])->assertRedirect(route('app.billing'));
        $this->assertSame([['sub_1', 'price_y', 'year']], $this->gateway->scheduled);

        $this->asDevice($this->device)->post(route('app.billing.interval'), ['interval' => 'week'])->assertSessionHasErrors('interval');
        $this->assertCount(1, $this->gateway->scheduled);
    }

    public function test_the_revert_button_releases_the_schedule(): void
    {
        $this->asDevice($this->device)->post(route('app.billing.interval.revert'))->assertRedirect(route('app.billing'));

        $this->assertSame(['sub_1'], $this->gateway->reverted);
    }

    public function test_a_stripe_failure_shows_the_gateway_error_and_changes_nothing(): void
    {
        $this->gateway->fails = true;

        $this->asDevice($this->device)->post(route('app.billing.cancel'))->assertRedirect(route('app.billing'))->assertSessionHasErrors('gateway');

        $this->assertNull(Account::query()->findOrFail($this->account->id)->subscription_cancel_at);
    }

    public function test_with_the_flag_off_and_without_a_login_the_new_routes_are_closed(): void
    {
        config(['ftdsk.billing.enabled' => false]);
        foreach (['app.billing.cancel', 'app.billing.resume', 'app.billing.card', 'app.billing.interval', 'app.billing.interval.revert'] as $name) {
            $this->asDevice($this->device)->post(route($name))->assertNotFound();
        }

        config(['ftdsk.billing.enabled' => true]);
        $this->asNewBrowser()->post(route('app.billing.cancel'))->assertUnauthorized();

        $this->assertSame([], $this->gateway->cancellations);
    }

    private function date(string $utc): string
    {
        return Carbon::parse($utc, 'UTC')->settings(['locale' => 'lt'])->isoFormat(Locales::dateFormat('lt'));
    }
}
