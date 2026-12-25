<?php

namespace Tests\Feature\Billing;

use App\Enums\BillingInterval;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Services\PaymentGateway;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

/**
 * „Rinktis ftdsk+“ kabinete (B4, B10, D-479, D-483, D-489): forma, Checkout Session sukūrimas ir grįžimas iš Stripe.
 * Stripe nekviečiamas: šliuzas – FakePaymentGateway. Laikas sustabdytas.
 */
class BillingCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const string NOW = '2027-03-01 12:00:00';

    private FakePaymentGateway $gateway;

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        config([
            'ftdsk.billing.enabled' => true,
            'ftdsk.billing.countries' => ['LT'],
            'ftdsk.billing.terms_version' => '2027-03-01',
            'ftdsk.billing.prices' => [
                'month' => ['normal' => 'price_m', 'invited' => 'price_m_inv'],
                'year' => ['normal' => 'price_y', 'invited' => 'price_y_inv'],
            ],
            'ftdsk.landing.price_monthly_cents' => 1990,
            'ftdsk.landing.price_yearly_cents' => 19900,
        ]);

        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_screens_are_closed_to_a_browser_without_a_device(): void
    {
        $this->asNewBrowser()->get(route('app.billing'))->assertUnauthorized();
        $this->asNewBrowser()->post(route('app.billing.checkout'), $this->person())->assertUnauthorized();
        $this->asNewBrowser()->get(route('app.billing.return'))->assertUnauthorized();

        $this->assertSame([], $this->gateway->requests);
    }

    public function test_a_free_account_sees_the_form_and_that_the_money_is_taken_at_once(): void
    {
        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertSee('name="buyer_type"', false)
            ->assertSee('name="terms"', false)
            ->assertSee('name="immediate_start"', false)
            ->assertSee(__('billing.window.charge_now', ['amount' => $this->money(1990)]));
    }

    public function test_an_account_with_a_plan_far_from_its_end_sees_when_the_button_appears_and_no_form(): void
    {
        $this->account->forceFill(['plan' => 'plus', 'plan_until' => Carbon::parse(self::NOW)->addDays(40)->endOfDay()])->save();

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertDontSee('name="buyer_type"', false)
            ->assertSee(__('billing.window.opens_at', ['date' => $this->date(Carbon::parse(self::NOW)->addDays(10)->endOfDay()), 'days' => 30]));
    }

    public function test_inside_the_window_the_card_is_asked_now_and_the_money_on_the_plan_end_date(): void
    {
        $until = Carbon::parse(self::NOW)->addDays(10)->endOfDay();
        $this->account->forceFill(['plan' => 'plus', 'plan_until' => $until])->save();

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertSee('name="buyer_type"', false)
            ->assertSee(__('billing.window.trial', ['amount' => $this->money(1990), 'date' => $this->date($until)]));
    }

    public function test_so_close_to_the_end_that_stripe_refuses_a_trial_the_text_says_nothing_is_taken_now(): void
    {
        $until = Carbon::parse(self::NOW)->addHours(24);
        $this->account->forceFill(['plan' => 'plus', 'plan_until' => $until])->save();

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertSee(__('billing.window.anchored', ['amount' => $this->money(1990), 'date' => $this->date($until)]));
    }

    public function test_a_plan_without_an_end_date_needs_no_payment_and_a_live_subscription_says_so(): void
    {
        $this->account->forceFill(['plan' => 'plus', 'plan_until' => null])->save();

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertDontSee('name="buyer_type"', false)
            ->assertSee(__('billing.not_needed'));

        $this->account->forceFill(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'trialing'])->save();

        $this->asDevice($this->device)->get(route('app.billing'))->assertOk()->assertSee(__('billing.subscribed'));
    }

    public function test_a_valid_person_form_creates_a_session_and_sends_the_browser_to_stripe(): void
    {
        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())
            ->assertRedirect(FakePaymentGateway::URL);

        $this->assertCount(1, $this->gateway->requests);
        $request = $this->gateway->requests[0];
        $expectedCustomer = 'cus_created_'.$this->account->id;
        $this->assertSame($expectedCustomer, $this->account->fresh()->stripe_customer_id);
        $this->assertSame([[$this->account->id, $this->account->email]], $this->gateway->ensuredCustomers);
        $this->assertSame([$expectedCustomer], $this->gateway->expiredSessionsFor);
        $this->assertSame([
            'ensureCustomer:'.$this->account->id,
            'expire:'.$expectedCustomer,
            'createCheckout:'.$expectedCustomer,
        ], $this->gateway->order);
        $this->assertSame($expectedCustomer, $request->customerId);
        $this->assertSame((string) $this->account->id, $request->accountId);
        $this->assertSame(BillingInterval::Month, $request->interval);
        $this->assertSame('price_m', $request->priceId);
        $this->assertSame(route('app.billing.return'), $request->successUrl);
        $this->assertSame(route('app.billing'), $request->cancelUrl);

        $profile = BillingProfile::query()->findOrFail($this->account->id);
        $this->assertSame('Ona Žėrutė', $profile->name);
        $this->assertSame('2027-03-01', $profile->terms_version);
        $this->assertNotNull($profile->immediate_start_at);

        $this->gateway->ensuredCustomers = [];
        $this->gateway->expiredSessionsFor = [];
        $this->gateway->order = [];

        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())
            ->assertRedirect(FakePaymentGateway::URL);

        $this->assertSame([], $this->gateway->ensuredCustomers);
        $this->assertSame([$expectedCustomer], $this->gateway->expiredSessionsFor);
        $this->assertSame(['expire:'.$expectedCustomer, 'createCheckout:'.$expectedCustomer], $this->gateway->order);
    }

    public function test_a_disputed_account_cannot_open_a_new_checkout(): void
    {
        $this->account->forceFill(['payment_disputed_at' => Carbon::parse(self::NOW)])->save();

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertDontSee('name="buyer_type"', false)
            ->assertDontSee(__('billing.not_needed'))
            ->assertSee(__('billing.disputed'));

        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())
            ->assertRedirect(route('app.billing'))
            ->assertSessionHasErrors('purchase');

        $this->assertSame([], $this->gateway->requests);
    }

    public function test_draft_terms_hide_the_form_and_block_checkout_in_live_mode(): void
    {
        $this->gateway->live = true;
        config(['ftdsk.billing.terms_version' => 'draft-2026-12']);

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertDontSee('name="buyer_type"', false)
            ->assertSee(__('billing.unavailable_now'));

        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())
            ->assertRedirect(route('app.billing'))
            ->assertSessionHasErrors('purchase');

        $this->assertSame([], $this->gateway->requests);
    }

    public function test_a_live_key_without_live_events_hides_the_form_and_blocks_checkout(): void
    {
        $this->gateway->live = true;
        config(['ftdsk.billing.terms_version' => '2027-03-01', 'ftdsk.billing.allow_live_events' => false]);

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertDontSee('name="buyer_type"', false)
            ->assertSee(__('billing.unavailable_now'));

        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())
            ->assertRedirect(route('app.billing'))
            ->assertSessionHasErrors('purchase');

        $this->assertSame([], $this->gateway->requests);
    }

    public function test_a_year_and_an_invited_account_pick_their_own_price(): void
    {
        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person(['interval' => 'year']))->assertRedirect(FakePaymentGateway::URL);
        $this->assertSame('price_y', $this->gateway->requests[0]->priceId);

        $this->account->forceFill(['price_locked_until' => '2030-03-31'])->save();

        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person(['interval' => 'month']))->assertRedirect(FakePaymentGateway::URL);
        $this->assertSame('price_m_inv', $this->gateway->requests[1]->priceId);
    }

    public function test_a_refused_form_goes_back_with_the_errors_and_the_input_and_calls_nobody(): void
    {
        $this->asDevice($this->device)->from(route('app.billing'))
            ->post(route('app.billing.checkout'), $this->person(['country' => 'LV', 'immediate_start' => null]))
            ->assertRedirect(route('app.billing'))
            ->assertSessionHasErrors(['country', 'immediate_start'])
            ->assertSessionHasInput('name', 'Ona Žėrutė');

        $this->assertSame([], $this->gateway->requests);
        $this->assertSame(0, BillingProfile::query()->count());
    }

    public function test_an_unknown_interval_is_refused(): void
    {
        $this->asDevice($this->device)->from(route('app.billing'))
            ->post(route('app.billing.checkout'), $this->person(['interval' => 'week']))
            ->assertSessionHasErrors('interval');

        $this->assertSame([], $this->gateway->requests);
    }

    public function test_the_window_is_counted_again_when_the_session_is_made_not_when_the_form_was_shown(): void
    {
        $this->account->forceFill(['plan' => 'plus', 'plan_until' => Carbon::parse(self::NOW)->addDays(40)->endOfDay()])->save();

        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())
            ->assertRedirect(route('app.billing'))
            ->assertSessionHasErrors('purchase');

        $this->assertSame([], $this->gateway->requests);
        $this->assertSame(0, BillingProfile::query()->count());
    }

    public function test_a_live_subscription_blocks_a_second_purchase(): void
    {
        $this->account->forceFill(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active'])->save();

        $this->asDevice($this->device)->get(route('app.billing'))->assertOk()->assertDontSee('name="buyer_type"', false);
        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())->assertSessionHasErrors('purchase');

        $this->assertSame([], $this->gateway->requests);
    }

    public function test_a_gateway_failure_goes_back_with_a_message_and_keeps_the_input(): void
    {
        $this->gateway->fails = true;

        $this->asDevice($this->device)->from(route('app.billing'))
            ->post(route('app.billing.checkout'), $this->person())
            ->assertRedirect(route('app.billing'))
            ->assertSessionHasErrors('gateway')
            ->assertSessionHasInput('name', 'Ona Žėrutė');
    }

    public function test_coming_back_from_stripe_only_says_we_wait_and_never_moves_the_plan(): void
    {
        $until = Carbon::parse(self::NOW)->addDays(10)->endOfDay();
        $this->account->forceFill(['plan' => 'plus', 'plan_until' => $until])->save();

        $this->asDevice($this->device)->get(route('app.billing.return'))
            ->assertOk()
            ->assertSee(__('billing.return.waiting'));

        $account = $this->account->fresh();
        $this->assertSame($until->getTimestamp(), $account->plan_until?->getTimestamp());
        $this->assertNull($account->stripe_subscription_id);
    }

    public function test_the_form_prints_the_buyer_labels_and_the_company_withdrawal_notice(): void
    {
        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertSee(__('billing.buyer.person'))
            ->assertSee(__('billing.buyer.company'))
            ->assertSee(__('billing.buyer.company_no_withdrawal'))
            ->assertSee(__('billing.consent.immediate_start'))
            ->assertSee(__('billing.consent.terms'))
            ->assertDontSee('billing.buyer.', false);
    }

    public function test_a_company_form_goes_to_stripe_without_the_withdrawal_mark(): void
    {
        $this->asDevice($this->device)->post(route('app.billing.checkout'), [
            'interval' => 'year', 'buyer_type' => 'company', 'name' => 'UAB Kadras', 'company_code' => '305000000',
            'address' => 'Gedimino pr. 1, Vilnius', 'country' => 'LT', 'terms' => '1',
        ])->assertRedirect(FakePaymentGateway::URL);

        $profile = BillingProfile::query()->findOrFail($this->account->id);
        $this->assertSame('305000000', $profile->company_code);
        $this->assertNull($profile->immediate_start_at);
        $this->assertSame('price_y', $this->gateway->requests[0]->priceId);
    }

    public function test_the_errors_are_printed_next_to_the_form_and_the_immediate_start_mark_is_never_pre_ticked(): void
    {
        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())->assertRedirect(FakePaymentGateway::URL);

        $this->asDevice($this->device)->get(route('app.billing'))
            ->assertOk()
            ->assertSee('value="Ona Žėrutė"', false)
            ->assertDontSee('name="immediate_start" value="1" checked', false);

        $this->followingRedirects()->asDevice($this->device)->from(route('app.billing'))
            ->post(route('app.billing.checkout'), $this->person(['terms' => null, 'immediate_start' => null]))
            ->assertSee(__('billing.error.terms'))
            ->assertSee(__('billing.error.immediate_start'));
    }

    public function test_an_interval_sent_as_a_list_is_refused_not_a_server_error(): void
    {
        $this->asDevice($this->device)->from(route('app.billing'))
            ->post(route('app.billing.checkout'), $this->person(['interval' => ['month']]))
            ->assertSessionHasErrors('interval');

        $this->assertSame([], $this->gateway->requests);
    }

    public function test_a_missing_price_id_says_try_later_and_saves_nothing(): void
    {
        config(['ftdsk.billing.prices.month.normal' => '']);

        $this->asDevice($this->device)->from(route('app.billing'))
            ->post(route('app.billing.checkout'), $this->person())
            ->assertRedirect(route('app.billing'))
            ->assertSessionHasErrors('gateway');

        $this->assertSame([], $this->gateway->requests);
        $this->assertSame(0, BillingProfile::query()->count());
    }

    public function test_the_checkout_route_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person(['country' => 'LV']));
        }

        $this->asDevice($this->device)->post(route('app.billing.checkout'), $this->person())->assertStatus(429);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function person(array $override = []): array
    {
        return $override + [
            'interval' => 'month', 'buyer_type' => 'person', 'name' => 'Ona Žėrutė', 'country' => 'LT',
            'terms' => '1', 'immediate_start' => '1',
        ];
    }

    private function money(int $cents): string
    {
        return (string) Number::currency($cents / 100, 'EUR', Locales::default(), $cents % 100 === 0 ? 0 : 2);
    }

    private function date(Carbon $at): string
    {
        return $at->copy()->utc()->locale(Locales::default())->isoFormat(Locales::dateFormat(Locales::default()));
    }
}
