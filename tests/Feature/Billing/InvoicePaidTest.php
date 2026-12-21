<?php

namespace Tests\Feature\Billing;

use App\Alerts\AlertChannel;
use App\Enums\BillingInterval;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Models\StripeEvent;
use App\Services\Billing\StripeInvoice;
use App\Services\Billing\WebhookEvent;
use App\Services\InvoiceIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\Support\SendsStripeEvents;
use Tests\TestCase;

/**
 * invoice.paid (D-459, D-483, docs/billing.md): plan_until = apmokėto laikotarpio pabaiga ir mūsų sąskaita, vienas kartą.
 * Nulinė sąskaita plano nejudina ir dokumento nekuria. Įvykių tvarka nesvarbi. Stripe nekviečiamas; laikas sustabdytas.
 */
class InvoicePaidTest extends TestCase
{
    use RefreshDatabase;
    use SendsStripeEvents;

    private const string NOW = '2027-03-12 09:00:00';

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        $this->useWebhookSecret();
        config([
            'ftdsk.billing.prices' => [
                'month' => ['normal' => 'price_m', 'invited' => 'price_m_inv'],
                'year' => ['normal' => 'price_y', 'invited' => 'price_y_inv'],
            ],
        ]);

        $this->account = $this->accountOf($this->signIn());
        $this->account->forceFill(['email' => 'photo@example.test', 'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1'])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_paid_invoice_moves_plan_until_to_the_end_of_the_paid_period_and_issues_one_document(): void
    {
        $this->profile();

        $this->paid('in_1', start: '2027-03-11 23:59:59', end: '2027-04-11 23:59:59', price: 'price_m')->assertOk();

        $this->assertSame([], $this->channel()->messages);
        $account = $this->fresh();
        $this->assertSame(Plan::Plus, $account->plan);
        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $account->plan_until);
        $this->assertSame('month', $account->subscription_interval);

        $invoice = Invoice::query()->sole();
        $this->assertSame('invoice', $invoice->kind->value);
        $this->assertSame('FTD', $invoice->series);
        $this->assertSame(1, $invoice->number);
        $this->assertSame('FTD-000001', $invoice->full_number);
        $this->assertSame($this->account->id, $invoice->account_id);
        $this->assertSame('in_1', $invoice->stripe_invoice_id);
        $this->assertSame('ch_1', $invoice->stripe_charge_id);
        $this->assertSame('month', $invoice->interval->value);
        $this->assertSame('2027-03-12', $invoice->service_from->toDateString());
        $this->assertSame('2027-04-11', $invoice->service_to->toDateString());
        $this->assertSame([1990, 0, 0, 1990], [$invoice->amount_net, $invoice->vat_rate_bp, $invoice->vat_amount, $invoice->amount_gross]);
        $this->assertSame('EUR', $invoice->currency);
        $this->assertEquals(Carbon::now(), $invoice->issued_at);
    }

    public function test_the_document_carries_a_copy_of_the_buyer_details_and_later_edits_do_not_touch_it(): void
    {
        $this->profile(['buyer_type' => 'company', 'name' => 'UAB Pavyzdys', 'company_code' => '123456789', 'vat_code' => 'LT123456789', 'address' => 'Gedimino pr. 1, Vilnius']);

        $this->paid('in_1')->assertOk();

        BillingProfile::query()->whereKey($this->account->id)->update(['name' => 'Pakeista']);

        $invoice = Invoice::query()->sole();
        $this->assertSame('company', $invoice->buyer_type->value);
        $this->assertSame('UAB Pavyzdys', $invoice->buyer_name);
        $this->assertSame('123456789', $invoice->buyer_company_code);
        $this->assertSame('LT123456789', $invoice->buyer_vat_code);
        $this->assertSame('Gedimino pr. 1, Vilnius', $invoice->buyer_address);
        $this->assertSame('LT', $invoice->buyer_country);
        $this->assertSame('photo@example.test', $invoice->buyer_email);
    }

    public function test_the_yearly_price_makes_a_yearly_document(): void
    {
        $this->profile();

        $this->paid('in_y', start: '2027-03-11 23:59:59', end: '2028-03-11 23:59:59', price: 'price_y_inv', amount: 19900)->assertOk();

        $invoice = Invoice::query()->sole();
        $this->assertSame('year', $invoice->interval->value);
        $this->assertSame(19900, $invoice->amount_gross);
        $this->assertSame('year', $this->fresh()->subscription_interval);
    }

    public function test_the_same_invoice_in_another_event_gives_no_second_document_and_no_second_shift(): void
    {
        $this->profile();

        $this->paid('in_1', eventId: 'evt_a')->assertOk();
        $until = $this->fresh()->plan_until;

        $this->paid('in_1', eventId: 'evt_b')->assertOk();

        $this->assertSame(1, Invoice::query()->count());
        $this->assertEquals($until, $this->fresh()->plan_until);
    }

    public function test_the_same_event_twice_changes_nothing_the_second_time(): void
    {
        $this->profile();

        $this->paid('in_1', eventId: 'evt_a')->assertOk();
        $this->paid('in_1', eventId: 'evt_a')->assertOk();

        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_a_zero_invoice_moves_nothing_and_issues_nothing(): void
    {
        $this->profile();
        $this->account->forceFill(['plan' => Plan::Plus, 'plan_until' => Carbon::parse('2027-03-20 23:59:59')])->save();

        $this->paid('in_0', start: '2027-03-20 23:59:59', end: '2027-04-20 23:59:59', amount: 0)->assertOk();

        $this->assertEquals(Carbon::parse('2027-03-20 23:59:59', 'UTC'), $this->fresh()->plan_until);
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_two_periods_in_either_order_end_in_the_same_place_and_both_get_a_document(): void
    {
        $this->profile();
        $first = ['start' => '2027-03-11 23:59:59', 'end' => '2027-04-11 23:59:59'];
        $second = ['start' => '2027-04-11 23:59:59', 'end' => '2027-05-11 23:59:59'];

        $this->paid('in_2', ...$second)->assertOk();
        $this->paid('in_1', ...$first)->assertOk();

        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
        $this->assertSame(2, Invoice::query()->count());
    }

    public function test_a_payment_for_a_forgotten_older_period_does_not_pull_plan_until_back(): void
    {
        $this->profile();
        $this->account->forceFill(['plan' => Plan::Plus, 'plan_until' => Carbon::parse('2027-06-11 23:59:59')])->save();

        $this->paid('in_old', start: '2027-03-11 23:59:59', end: '2027-04-11 23:59:59')->assertOk();

        $this->assertEquals(Carbon::parse('2027-06-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_a_late_monthly_invoice_does_not_turn_a_yearly_account_back_into_monthly(): void
    {
        $this->profile();

        $this->paid('in_year', start: '2027-03-11 23:59:59', end: '2028-03-11 23:59:59', price: 'price_y', amount: 19900)->assertOk();
        $this->paid('in_old_month', start: '2027-02-11 23:59:59', end: '2027-03-11 23:59:59')->assertOk();

        $this->assertSame('year', $this->fresh()->subscription_interval);
        $this->assertEquals(Carbon::parse('2028-03-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_a_payment_without_a_period_is_not_swallowed(): void
    {
        $this->stripeEvent('invoice.paid', [
            'id' => 'in_noperiod',
            'customer' => 'cus_1',
            'amount_paid' => 1990,
            'currency' => 'eur',
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_1']],
            'lines' => ['data' => []],
        ])->assertStatus(500);

        $this->assertSame(0, Invoice::query()->count());
        $this->assertNull(StripeEvent::query()->first()?->processed_at);
    }

    public function test_a_free_account_that_pays_becomes_plus_and_loses_the_raw_erase_date(): void
    {
        $this->profile();
        $this->account->forceFill(['plan' => Plan::Free, 'plan_until' => null, 'raw_erase_after' => Carbon::now()->addDays(10)])->save();

        $this->paid('in_1', start: '2027-03-12 09:00:00', end: '2027-04-12 09:00:00')->assertOk();

        $account = $this->fresh();
        $this->assertSame(Plan::Plus, $account->plan);
        $this->assertNull($account->raw_erase_after);
    }

    public function test_an_invoice_of_another_subscription_of_the_same_account_issues_nothing_and_moves_nothing(): void
    {
        $this->profile();

        $this->paid('in_dup', subscription: 'sub_other')->assertOk();

        $this->assertSame(0, Invoice::query()->count());
        $this->assertNull($this->fresh()->plan_until);
        $this->assertSame('sub_1', $this->fresh()->stripe_subscription_id);
    }

    public function test_an_account_found_by_the_metadata_gets_its_stripe_ids_filled_in(): void
    {
        $this->profile();
        $this->account->forceFill(['stripe_customer_id' => null, 'stripe_subscription_id' => null])->save();

        $this->paid('in_1', customer: 'cus_new', subscription: 'sub_new', metadataAccount: $this->account->id)->assertOk();

        $account = $this->fresh();
        $this->assertSame('cus_new', $account->stripe_customer_id);
        $this->assertSame('sub_new', $account->stripe_subscription_id);
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_an_invoice_nobody_owns_and_a_one_off_invoice_are_ignored(): void
    {
        $this->paid('in_x', customer: 'cus_unknown', subscription: 'sub_unknown')->assertOk();
        $this->stripeEvent('invoice.paid', ['id' => 'in_one_off', 'customer' => 'cus_1', 'amount_paid' => 500, 'currency' => 'eur', 'lines' => ['data' => []]])->assertOk();

        $this->assertSame(0, Invoice::query()->count());
        $this->assertNull($this->fresh()->plan_until);
    }

    public function test_the_document_numbers_run_one_after_another(): void
    {
        $this->profile();

        $this->paid('in_1')->assertOk();
        $this->paid('in_2', start: '2027-04-11 23:59:59', end: '2027-05-11 23:59:59')->assertOk();

        $this->assertSame([1, 2], Invoice::query()->orderBy('number')->pluck('number')->all());
    }

    public function test_a_late_invoice_for_a_canceled_subscription_does_not_reattach_it_but_keeps_the_payment_and_document(): void
    {
        $this->profile();

        foreach (['canceled', 'incomplete_expired'] as $index => $deadStatus) {
            $this->account = $this->fresh();
            $this->account->forceFill(['plan' => Plan::Free, 'stripe_subscription_id' => null, 'subscription_status' => $deadStatus, 'plan_until' => null])->save();

            $this->paid('in_dead_'.$index, subscription: 'sub_dead_'.$index, amount: 0)->assertOk();
            $this->assertNull($this->fresh()->stripe_subscription_id, $deadStatus.' zero');

            $this->paid('in_dead_paid_'.$index, start: '2027-03-11 23:59:59', end: '2027-04-11 23:59:59', subscription: 'sub_dead_'.$index)->assertOk();
            $account = $this->fresh();
            $this->assertNull($account->stripe_subscription_id, $deadStatus.' paid');
            $this->assertSame($deadStatus, $account->subscription_status, $deadStatus.' status');
            $this->assertSame(Plan::Plus, $account->plan, $deadStatus.' plan');
            $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $account->plan_until);
        }

        $this->assertSame(2, Invoice::query()->count());
    }

    public function test_basil_invoice_picks_regular_subscription_line_and_payment_reference(): void
    {
        $this->profile();
        $prorationStart = Carbon::parse('2027-02-01 00:00:00', 'UTC')->getTimestamp();
        $prorationEnd = Carbon::parse('2027-02-15 00:00:00', 'UTC')->getTimestamp();
        $regularStart = Carbon::parse('2027-03-11 23:59:59', 'UTC')->getTimestamp();
        $regularEnd = Carbon::parse('2027-04-11 23:59:59', 'UTC')->getTimestamp();

        $this->stripeEvent('invoice.paid', [
            'id' => 'in_basil',
            'customer' => 'cus_1',
            'customer_email' => 'photo@example.test',
            'amount_paid' => 1990,
            'currency' => 'eur',
            'billing_reason' => 'subscription_cycle',
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_1']],
            'payments' => ['data' => [
                ['status' => 'canceled', 'payment' => ['type' => 'payment_intent', 'payment_intent' => 'pi_ignored']],
                ['status' => 'paid', 'payment' => ['type' => 'payment_intent', 'payment_intent' => 'pi_basil']],
            ]],
            'lines' => ['data' => [
                [
                    'parent' => ['type' => 'subscription_item_details', 'subscription_item_details' => ['proration' => true]],
                    'period' => ['start' => $prorationStart, 'end' => $prorationEnd],
                    'pricing' => ['price_details' => ['price' => 'price_y']],
                ],
                [
                    'parent' => ['type' => 'subscription_item_details', 'subscription_item_details' => ['proration' => false]],
                    'period' => ['start' => $regularStart, 'end' => $regularEnd],
                    'pricing' => ['price_details' => ['price' => 'price_m']],
                ],
            ]],
        ])->assertOk();

        $invoice = Invoice::query()->sole();
        $this->assertSame('2027-03-12', $invoice->service_from->toDateString());
        $this->assertSame('2027-04-11', $invoice->service_to->toDateString());
        $this->assertSame('month', $invoice->interval->value);
        $this->assertSame('pi_basil', $invoice->stripe_charge_id);
        $this->assertEquals(Carbon::parse('2027-04-11 23:59:59', 'UTC'), $this->fresh()->plan_until);
    }

    public function test_a_paid_invoice_without_period_start_rolls_back_and_returns_500(): void
    {
        $this->profile();

        $this->stripeEvent('invoice.paid', [
            'id' => 'in_no_start',
            'customer' => 'cus_1',
            'customer_email' => 'photo@example.test',
            'amount_paid' => 1990,
            'currency' => 'eur',
            'billing_reason' => 'subscription_cycle',
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_1']],
            'lines' => ['data' => [[
                'period' => ['end' => Carbon::parse('2027-04-11 23:59:59', 'UTC')->getTimestamp()],
                'pricing' => ['price_details' => ['price' => 'price_unknown']],
            ]]],
        ], 'evt_no_start')->assertStatus(500);

        $this->assertSame(0, Invoice::query()->count());
        $this->assertNull($this->fresh()->plan_until);
        $this->assertCount(1, $this->channel()->messages);
        $this->assertStringContainsString('evt_no_start', $this->channel()->messages[0]);
        $this->assertStringContainsString('in_no_start', $this->channel()->messages[0]);
        $this->assertStringNotContainsString('photo@example.test', $this->channel()->messages[0]);
    }

    public function test_invoice_issuer_rejects_non_eur_and_missing_period(): void
    {
        $issuer = app(InvoiceIssuer::class);
        $event = new WebhookEvent('evt_1', 'invoice.paid', 0, false, []);
        $this->assertNull(StripeInvoice::fromEvent($event));

        $usd = new StripeInvoice('in_usd', 'cus_1', 'sub_1', null, 1990, 'USD', 'subscription_cycle', 1, 100, 200, 'price_m', null, null, null, null);
        $missingStart = new StripeInvoice('in_nostart', 'cus_1', 'sub_1', null, 1990, 'EUR', 'subscription_cycle', 1, null, 200, 'price_m', null, null, null, null);
        $reversedPeriod = new StripeInvoice('in_rev', 'cus_1', 'sub_1', null, 1990, 'EUR', 'subscription_cycle', 1, 300, 200, 'price_m', null, null, null, null);
        $equalPeriod = new StripeInvoice('in_eq', 'cus_1', 'sub_1', null, 1990, 'EUR', 'subscription_cycle', 1, 200, 200, 'price_m', null, null, null, null);

        $cases = [
            [$usd, 'Invoice currency must be EUR: in_usd'],
            [$missingStart, 'Invoice service period is required and valid: in_nostart'],
            [$reversedPeriod, 'Invoice service period is required and valid: in_rev'],
            [$equalPeriod, 'Invoice service period is required and valid: in_eq'],
        ];

        foreach ($cases as [$bad, $message]) {
            try {
                $issuer->issue($this->account, $bad, BillingInterval::Month);
                $this->fail('Invalid invoice must be refused: '.$bad->id);
            } catch (InvalidArgumentException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }

        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_invoice_issuer_accepts_lowercase_eur_and_applies_buyer_fallbacks(): void
    {
        $issuer = app(InvoiceIssuer::class);
        $this->profile(['country' => 'DE', 'name' => 'Kunde GmbH']);

        $fromProfile = $issuer->issue(
            $this->account,
            new StripeInvoice('in_lower_eur', 'cus_1', 'sub_1', null, 1990, 'eur', 'subscription_cycle', 1, 100, 200, 'price_m', null, null, 'stripe@example.test', 'Stripe Name'),
            BillingInterval::Month,
        );
        $this->assertNotNull($fromProfile);
        $this->assertSame('EUR', $fromProfile->currency);
        $this->assertSame('DE', $fromProfile->buyer_country);
        $this->assertSame('Kunde GmbH', $fromProfile->buyer_name);
        $this->assertSame('photo@example.test', $fromProfile->buyer_email);

        BillingProfile::query()->whereKey($this->account->id)->delete();

        $fromAccount = $issuer->issue(
            $this->account,
            new StripeInvoice('in_fb_account', 'cus_1', 'sub_1', null, 1990, 'EUR', 'subscription_cycle', 1, 100, 200, 'price_m', null, null, 'stripe@example.test', 'Stripe Ignored'),
            BillingInterval::Month,
        );
        $this->assertNotNull($fromAccount);
        $this->assertSame('photo@example.test', $fromAccount->buyer_name);
        $this->assertSame('photo@example.test', $fromAccount->buyer_email);
        $this->assertSame('LT', $fromAccount->buyer_country);

        $this->account->forceFill(['email' => null])->save();

        $fromCustomerName = $issuer->issue(
            $this->account,
            new StripeInvoice('in_fb_name', 'cus_1', 'sub_1', null, 1990, 'EUR', 'subscription_cycle', 1, 100, 200, 'price_m', null, null, 'stripe@example.test', 'Stripe Vardas'),
            BillingInterval::Month,
        );
        $this->assertNotNull($fromCustomerName);
        $this->assertSame('Stripe Vardas', $fromCustomerName->buyer_name);
        $this->assertSame('stripe@example.test', $fromCustomerName->buyer_email);
        $this->assertSame('LT', $fromCustomerName->buyer_country);

        $fromEmail = $issuer->issue(
            $this->account,
            new StripeInvoice('in_fb_email', 'cus_1', 'sub_1', null, 1990, 'EUR', 'subscription_cycle', 1, 100, 200, 'price_m', null, null, 'only@example.test', null),
            BillingInterval::Month,
        );
        $this->assertNotNull($fromEmail);
        $this->assertSame('only@example.test', $fromEmail->buyer_name);
        $this->assertSame('only@example.test', $fromEmail->buyer_email);

        $fromDash = $issuer->issue(
            $this->account,
            new StripeInvoice('in_fb_dash', 'cus_1', 'sub_1', null, 1990, 'EUR', 'subscription_cycle', 1, 100, 200, 'price_m', null, null, null, null),
            BillingInterval::Month,
        );
        $this->assertNotNull($fromDash);
        $this->assertSame('-', $fromDash->buyer_name);
        $this->assertSame('', $fromDash->buyer_email);
    }

    public function test_a_non_eur_paid_invoice_rolls_back_and_does_not_move_plan_until(): void
    {
        $this->profile();
        $this->channel()->down = true;
        Log::spy();

        $this->stripeEvent('invoice.paid', [
            'id' => 'in_usd_evt',
            'customer' => 'cus_1',
            'customer_email' => 'photo@example.test',
            'amount_paid' => 1990,
            'currency' => 'usd',
            'billing_reason' => 'subscription_cycle',
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_1']],
            'lines' => ['data' => [[
                'period' => [
                    'start' => Carbon::parse('2027-03-11 23:59:59', 'UTC')->getTimestamp(),
                    'end' => Carbon::parse('2027-04-11 23:59:59', 'UTC')->getTimestamp(),
                ],
                'pricing' => ['price_details' => ['price' => 'price_m']],
            ]]],
        ], 'evt_usd')->assertStatus(500);

        $this->assertSame(0, Invoice::query()->count());
        $this->assertNull($this->fresh()->plan_until);
        Log::shouldHaveReceived('error')->with('Could not deliver the invoice issuer alert.', ['event' => 'evt_usd', 'invoice' => 'in_usd_evt', 'error' => 'The fake channel is down.'])->once();

        $this->channel()->down = false;
        $this->stripeEvent('invoice.paid', [
            'id' => 'in_usd_evt',
            'customer' => 'cus_1',
            'customer_email' => 'photo@example.test',
            'amount_paid' => 1990,
            'currency' => 'usd',
            'billing_reason' => 'subscription_cycle',
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_1']],
            'lines' => ['data' => [[
                'period' => [
                    'start' => Carbon::parse('2027-03-11 23:59:59', 'UTC')->getTimestamp(),
                    'end' => Carbon::parse('2027-04-11 23:59:59', 'UTC')->getTimestamp(),
                ],
                'pricing' => ['price_details' => ['price' => 'price_m']],
            ]]],
        ], 'evt_usd_2')->assertStatus(500);

        $this->assertCount(1, $this->channel()->messages);
        $this->assertStringContainsString('evt_usd_2', $this->channel()->messages[0]);
        $this->assertStringContainsString('in_usd_evt', $this->channel()->messages[0]);
        $this->assertStringNotContainsString('photo@example.test', $this->channel()->messages[0]);
    }

    public function test_without_a_profile_the_document_uses_the_account_details_and_the_plan_still_moves(): void
    {
        // Profilio nėra → naudojami paskyros duomenys, o ne klaida, kuri paliktų sumokėtą paskyrą be plano.

        $this->paid('in_1')->assertOk();

        $invoice = Invoice::query()->sole();
        $this->assertSame('person', $invoice->buyer_type->value);
        $this->assertSame('photo@example.test', $invoice->buyer_name);
        $this->assertSame(Plan::Plus, $this->fresh()->plan);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function profile(array $overrides = []): void
    {
        $profile = new BillingProfile;
        $profile->forceFill(array_merge(['account_id' => $this->account->id, 'buyer_type' => 'person', 'name' => 'Jonas Jonaitis', 'country' => 'LT'], $overrides))->save();
    }

    private function fresh(): Account
    {
        return Account::query()->findOrFail($this->account->id);
    }

    private function channel(): FakeAlertChannel
    {
        $channel = $this->app->make(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel;
    }

    /**
     * @return TestResponse<Response>
     */
    private function paid(
        string $invoice,
        string $start = '2027-03-11 23:59:59',
        string $end = '2027-04-11 23:59:59',
        string $price = 'price_m',
        int $amount = 1990,
        string $customer = 'cus_1',
        string $subscription = 'sub_1',
        ?string $metadataAccount = null,
        ?string $eventId = null,
    ) {
        $object = [
            'id' => $invoice,
            'customer' => $customer,
            'customer_email' => 'photo@example.test',
            'amount_paid' => $amount,
            'currency' => 'eur',
            'billing_reason' => 'subscription_cycle',
            'charge' => 'ch_1',
            'parent' => [
                'type' => 'subscription_details',
                'subscription_details' => [
                    'subscription' => $subscription,
                    'metadata' => $metadataAccount === null ? [] : ['account_id' => $metadataAccount],
                ],
            ],
            'lines' => ['data' => [[
                'period' => [
                    'start' => Carbon::parse($start, 'UTC')->getTimestamp(),
                    'end' => Carbon::parse($end, 'UTC')->getTimestamp(),
                ],
                'pricing' => ['price_details' => ['price' => $price]],
            ]]],
        ];

        return $this->stripeEvent('invoice.paid', $object, $eventId);
    }
}
