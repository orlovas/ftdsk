<?php

namespace Tests\Feature\Billing;

use App\Models\Account;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

/**
 * Pirkimas uždarytas žmonėms, kol Sergej neįjungė FTDSK_BILLING_ENABLED (D-492): /app/billing* atsako 404, o Stripe
 * nekviečiamas. Vebhuko maršruto vėliava neliečia (test režimo įvykiai turi būti apdorojami).
 */
class BillingFlagTest extends TestCase
{
    use RefreshDatabase;

    private FakePaymentGateway $gateway;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
        $this->device = $this->signIn();
    }

    public function test_the_flag_is_off_by_default(): void
    {
        $this->assertFalse(config('ftdsk.billing.enabled'));
    }

    public function test_with_the_flag_off_every_purchase_route_answers_404_for_a_signed_in_device(): void
    {
        config(['ftdsk.billing.enabled' => false, 'ftdsk.billing.countries' => ['LT']]);

        $this->asDevice($this->device)->get(route('app.billing'))->assertNotFound();
        $this->asDevice($this->device)->post(route('app.billing.checkout'), ['interval' => 'month'])->assertNotFound();
        $this->asDevice($this->device)->get(route('app.billing.return'))->assertNotFound();

        $this->assertSame([], $this->gateway->requests);
    }

    public function test_with_the_flag_on_the_screens_open(): void
    {
        config(['ftdsk.billing.enabled' => true]);

        $this->asDevice($this->device)->get(route('app.billing'))->assertOk();
        $this->asDevice($this->device)->get(route('app.billing.return'))->assertOk();
    }

    public function test_the_flag_does_not_hide_the_screens_from_the_login_wall(): void
    {
        config(['ftdsk.billing.enabled' => false]);

        $this->asNewBrowser()->get(route('app.billing'))->assertUnauthorized();
    }

    public function test_the_account_does_not_change_when_the_flag_is_off(): void
    {
        config(['ftdsk.billing.enabled' => false]);
        $account = $this->accountOf($this->device);
        $before = $account->only(['plan', 'plan_until', 'stripe_customer_id', 'stripe_subscription_id']);

        $this->asDevice($this->device)->post(route('app.billing.checkout'), ['interval' => 'month'])->assertNotFound();

        $this->assertEquals($before, Account::query()->find($account->id)->only(['plan', 'plan_until', 'stripe_customer_id', 'stripe_subscription_id']));
    }
}
