<?php

namespace Tests\Feature\Billing;

use App\Enums\Plan;
use App\Models\Account;
use App\Support\PurchaseWindow;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * B10: kada „Rinktis ftdsk+“ prieinamas ir kada nuskaičiuojami pirmi pinigai. Laikas sustabdytas: testai neturi
 * priklausyti nuo tikros datos.
 */
class PurchaseWindowTest extends TestCase
{
    private const string NOW = '2027-03-01 12:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        config([
            'ftdsk.billing.window_days' => 30,
            'ftdsk.billing.trial_end_min_hours' => 48,
            'ftdsk.billing.checkout_session_minutes' => 60,
            'ftdsk.billing.anchor_buffer_minutes' => 5,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_free_account_without_end_buys_now(): void
    {
        $start = PurchaseWindow::forAccount($this->account(Plan::Free, null));

        $this->assertTrue($start->available);
        $this->assertNull($start->trialEnd);
        $this->assertNull($start->billingAnchor);
        $this->assertNull($start->opensAt);
    }

    public function test_plus_whose_end_has_passed_buys_now_even_before_the_expiry_command(): void
    {
        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, Carbon::now()->subMinute()));

        $this->assertTrue($start->available);
        $this->assertNull($start->trialEnd);
        $this->assertNull($start->billingAnchor);
    }

    public function test_closer_than_the_session_lifetime_plus_buffer_buys_immediately(): void
    {
        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, Carbon::now()->addMinutes(64)));

        $this->assertTrue($start->available);
        $this->assertNull($start->trialEnd);
        $this->assertNull($start->billingAnchor);

        $anchored = PurchaseWindow::forAccount($this->account(Plan::Plus, Carbon::now()->addMinutes(65)));
        $this->assertNotNull($anchored->billingAnchor);
    }

    public function test_plus_ending_exactly_now_buys_now(): void
    {
        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, Carbon::now()));

        $this->assertTrue($start->available);
        $this->assertNull($start->trialEnd);
        $this->assertNull($start->billingAnchor);
    }

    public function test_a_window_shorter_than_stripe_minimum_anchors_the_cycle_as_soon_as_it_opens(): void
    {
        config(['ftdsk.billing.window_days' => 1]);
        $until = Carbon::now()->addDay();

        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, $until));

        $this->assertTrue($start->available);
        $this->assertNull($start->trialEnd);
        $this->assertNotNull($start->billingAnchor);
        $this->assertTrue($start->billingAnchor->equalTo($until));
    }

    public function test_more_than_window_before_the_end_the_button_is_hidden_until_it_opens(): void
    {
        $until = Carbon::now()->addDays(30)->addSecond();

        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, $until));

        $this->assertFalse($start->available);
        $this->assertNotNull($start->opensAt);
        $this->assertTrue($start->opensAt->equalTo($until->copy()->subDays(30)));
        $this->assertNull($start->trialEnd);
    }

    public function test_exactly_window_days_before_the_end_the_card_is_charged_on_the_end_day(): void
    {
        $until = Carbon::now()->addDays(30);

        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, $until));

        $this->assertTrue($start->available);
        $this->assertNotNull($start->trialEnd);
        $this->assertTrue($start->trialEnd->equalTo($until));
        $this->assertNull($start->billingAnchor);
    }

    public function test_the_shortest_trial_still_lasts_stripe_minimum_after_the_session_expires(): void
    {
        // 48 val. Stripe minimumas + 60 min. Checkout sesijos gyvenimas.
        $until = Carbon::now()->addHours(48)->addMinutes(60);

        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, $until));

        $this->assertTrue($start->available);
        $this->assertNotNull($start->trialEnd);
        $this->assertTrue($start->trialEnd->equalTo($until));
    }

    public function test_closer_than_stripe_minimum_anchors_the_billing_cycle_at_the_end_and_charges_nothing_now(): void
    {
        $until = Carbon::now()->addHours(48)->addMinutes(59);

        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, $until));

        $this->assertTrue($start->available);
        $this->assertNull($start->trialEnd);
        $this->assertNotNull($start->billingAnchor);
        $this->assertTrue($start->billingAnchor->equalTo($until));
    }

    public function test_plus_without_end_date_is_not_offered_a_purchase(): void
    {
        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, null));

        $this->assertFalse($start->available);
        $this->assertNull($start->opensAt);
    }

    public function test_the_window_follows_the_config(): void
    {
        config(['ftdsk.billing.window_days' => 10]);
        $until = Carbon::now()->addDays(11);

        $start = PurchaseWindow::forAccount($this->account(Plan::Plus, $until));

        $this->assertFalse($start->available);
        $this->assertNotNull($start->opensAt);
        $this->assertTrue($start->opensAt->equalTo($until->copy()->subDays(10)));
    }

    private function account(Plan $plan, ?Carbon $planUntil): Account
    {
        $account = new Account(['plan' => $plan]);
        $account->plan_until = $planUntil;

        return $account;
    }
}
