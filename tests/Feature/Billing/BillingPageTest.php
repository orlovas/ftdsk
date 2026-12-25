<?php

namespace Tests\Feature\Billing;

use App\Enums\Plan;
use App\Models\Account;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\FakePaymentGateway;
use Tests\Support\InvoiceFixtures;
use Tests\TestCase;

/**
 * Tarifo ir sąskaitų puslapių išdėstymas: kas kurioje grupėje ir kur veda grįžimas. Patys veiksmai – BillingCabinetTest.
 */
class BillingPageTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-04-12 09:00:00');
        config(['ftdsk.billing.enabled' => true]);
        $this->app->instance(PaymentGateway::class, new FakePaymentGateway);
        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->account->forceFill(['email' => 'ona@example.test'])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_plan_page_shows_only_the_latest_invoice_and_a_link_to_all(): void
    {
        $this->subscribe();
        $first = InvoiceFixtures::invoice($this->account);
        Carbon::setTestNow('2027-05-12 09:00:00');
        $second = InvoiceFixtures::invoice($this->account);

        $this->html('app.billing', [__('ftdsk.nav.billing'), __('billing.sub.heading'), $second->full_number, __('invoice.list.all'), __('billing.sub.end')], [$first->full_number]);
        $this->html('app.billing.invoices', [$second->full_number, $first->full_number]);
    }

    public function test_a_cancelled_subscription_has_resume_as_its_only_black_button(): void
    {
        $this->subscribe();
        $this->account->forceFill(['subscription_cancel_at' => Carbon::parse('2027-05-11 23:59:59', 'UTC')])->save();

        $this->html('app.billing', [__('billing.sub.heading'), __('billing.sub.card_unknown'), 'form__resume'], [route('app.billing.cancel')]);
    }

    #[TestWith(['lt'])]
    #[TestWith(['en'])]
    public function test_a_sentence_with_a_date_ends_with_one_dot(string $locale): void
    {
        $this->subscribe();
        $this->account->forceFill(['locale' => $locale])->save();

        $this->assertStringNotContainsString('..', strip_tags($this->html('app.billing')));
    }

    /** Pirkimą išjungus tarifo puslapis atsako 404, todėl nuorodos į jį nėra. */
    public function test_the_way_back_from_invoices_exists_only_while_the_plan_page_does(): void
    {
        $this->html('app.billing.invoices', [route('app.billing').'"']);

        config(['ftdsk.billing.enabled' => false]);
        $this->html('app.billing.invoices', [], [route('app.billing').'"']);
    }

    private function subscribe(): void
    {
        $this->account->forceFill([
            'plan' => Plan::Plus, 'plan_until' => '2027-06-11 23:59:59', 'stripe_customer_id' => 'cus_1',
            'stripe_subscription_id' => 'sub_1', 'subscription_interval' => 'month', 'subscription_status' => 'active',
        ])->save();
    }

    /**
     * @param  list<string>  $seen  šia tvarka
     * @param  list<string>  $unseen
     */
    private function html(string $route, array $seen = [], array $unseen = []): string
    {
        $page = $this->asDevice($this->device)->get(route($route))->assertOk()->assertSeeInOrder($seen, false);
        foreach ($unseen as $text) {
            $page->assertDontSee($text, false);
        }
        $html = (string) $page->getContent();
        $this->assertLessThanOrEqual(1, preg_match_all('/class="button(?! button--)[ "]/', $html));

        return $html;
    }
}
