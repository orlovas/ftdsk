<?php

namespace Tests\Feature\Billing;

use App\Alerts\AlertChannel;
use App\Enums\InvoiceKind;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\Invoice;
use App\Services\InvoiceIssuer;
use App\Services\PaymentGateway;
use App\Services\StripePaymentGateway;
use App\Support\ChargeRefunds;
use App\Support\StripeRefund;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakePaymentGateway;
use Tests\Support\InvoiceFixtures;
use Tests\Support\SendsStripeEvents;
use Tests\TestCase;

/**
 * Kreditinis dokumentas grąžinus pinigus (D-276, D-463, D-497, ToS 5.7): charge.refunded → vienas dokumentas vienam grąžinimui.
 * Stripe nekviečiamas; laikas sustabdytas.
 */
class CreditNoteTest extends TestCase
{
    use RefreshDatabase;
    use SendsStripeEvents;

    private Account $account;

    private Invoice $invoice;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-04-12 09:00:00');
        $this->useWebhookSecret();
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->account = $this->accountOf($this->signIn());
        $this->account->forceFill(['plan' => Plan::Plus, 'plan_until' => '2027-05-11 23:59:59', 'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active'])->save();
        $this->invoice = InvoiceFixtures::invoice($this->account, [
            'stripe_invoice_id' => 'in_1', 'stripe_charge_id' => null, 'buyer_name' => 'Ona Onaitė', 'buyer_type' => 'company',
            'buyer_company_code' => '123456789', 'buyer_vat_code' => 'LT123', 'buyer_address' => 'Vilnius',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_full_refund_gives_a_credit_note_for_the_whole_invoice(): void
    {
        $this->refunds('ch_1', 'in_1', [new StripeRefund('re_1', 1990)]);

        $this->refunded('ch_1')->assertOk();

        $credit = $this->credits()->sole();
        $this->assertSame(['credit_note', 'FTDK', 1, 'FTDK-000001'], [$credit->kind->value, $credit->series, $credit->number, $credit->full_number]);
        $this->assertSame($this->invoice->id, $credit->credits_invoice_id);
        $this->assertSame([1990, 0, 0, 1990, 'EUR'], [$credit->amount_net, $credit->vat_rate_bp, $credit->vat_amount, $credit->amount_gross, $credit->currency]);
        $this->assertSame(['re_1', null], [$credit->stripe_refund_id, $credit->stripe_invoice_id]);
        $this->assertSame('2027-04-12 09:00:00', $credit->issued_at->format('Y-m-d H:i:s'));
        $this->assertNull($credit->pdf_path);

        // Pirkėjas ir laikotarpis – iš pradinės sąskaitos, ne iš dabartinio profilio.
        foreach (['account_id', 'interval', 'buyer_type', 'buyer_name', 'buyer_company_code', 'buyer_vat_code', 'buyer_address', 'buyer_country', 'buyer_email'] as $column) {
            $this->assertEquals($this->invoice->refresh()->$column, $credit->$column, $column);
        }
        $this->assertSame(['2027-03-02', '2027-04-01'], [$credit->service_from->toDateString(), $credit->service_to->toDateString()]);

        // Pradinė sąskaita ir planas nepaliesti: planą tvarko tas, kas grąžino.
        $this->assertSame(1990, $this->invoice->amount_gross);
        $this->assertEquals(Carbon::parse('2027-05-11 23:59:59', 'UTC'), $this->account->refresh()->plan_until);
    }

    public function test_the_same_refund_never_gives_a_second_document(): void
    {
        $this->refunds('ch_1', 'in_1', [new StripeRefund('re_1', 500)]);

        $this->refunded('ch_1', 'evt_a')->assertOk();
        $this->refunded('ch_1', 'evt_a')->assertOk();
        $this->refunded('ch_1', 'evt_b')->assertOk();

        $this->assertSame(1, $this->credits()->count());
        $this->assertSame(2, (int) DB::table('document_sequences')->where('series', 'FTDK')->value('next_number'));
        $this->assertCount(1, $this->channel()->messages);
    }

    public function test_two_partial_refunds_give_two_numbers_even_when_both_come_with_one_event(): void
    {
        $this->refunds('ch_1', 'in_1', [new StripeRefund('re_1', 500), new StripeRefund('re_2', 1490)]);

        $this->refunded('ch_1')->assertOk();

        $this->assertSame([['re_1', 1, 500], ['re_2', 2, 1490]], $this->credits()->orderBy('number')->get()->map(fn (Invoice $credit) => [$credit->stripe_refund_id, $credit->number, $credit->amount_gross])->all());
    }

    public function test_the_invoice_is_found_by_the_payment_reference_when_stripe_names_no_invoice(): void
    {
        $byIntent = InvoiceFixtures::invoice($this->account, ['stripe_invoice_id' => 'in_2', 'stripe_charge_id' => 'pi_2']);
        $this->refunds('ch_2', null, [new StripeRefund('re_2', 100)]);

        $this->refunded('ch_2', intent: 'pi_2')->assertOk();

        $this->assertSame($byIntent->id, $this->credits()->sole()->credits_invoice_id);
    }

    public function test_a_refund_without_our_invoice_only_tells_the_operator(): void
    {
        // Dublio pinigai (D-491): mūsų sąskaitos už jį nebuvo, todėl taisyti nėra ko.
        $this->refunds('ch_x', 'in_x', [new StripeRefund('re_x', 1990)]);

        $this->refunded('ch_x')->assertOk();

        $this->assertSame(0, $this->credits()->count());
        $this->assertCount(1, $this->channel()->messages);
        $this->assertStringContainsString('re_x', $this->channel()->messages[0]);
    }

    public function test_a_refund_that_does_not_fit_tells_the_operator_and_does_not_hold_the_others(): void
    {
        // re_1 banko nepriimtas (Stripe jo neberodo), dokumentas jau yra; operatorius grąžino antrą kartą.
        app(InvoiceIssuer::class)->credit($this->invoice, new StripeRefund('re_1', 1500));
        $this->refunds('ch_1', 'in_1', [new StripeRefund('re_2', 1500), new StripeRefund('re_3', 490)]);

        $this->refunded('ch_1')->assertOk();

        $this->assertSame(['re_1', 're_3'], $this->credits()->orderBy('number')->pluck('stripe_refund_id')->all());
        $this->assertCount(2, $this->channel()->messages);
        $this->assertStringContainsString('re_2', $this->channel()->messages[0]);
        $this->assertStringContainsString('neišrašyta', $this->channel()->messages[0]);
    }

    public function test_a_failed_refund_tells_the_operator_that_the_client_has_no_money(): void
    {
        app(InvoiceIssuer::class)->credit($this->invoice, new StripeRefund('re_1', 1990));

        $this->stripeEvent('refund.failed', ['id' => 're_1', 'object' => 'refund', 'charge' => 'ch_1', 'status' => 'failed'])->assertOk();
        $this->stripeEvent('refund.failed', ['id' => 're_9', 'object' => 'refund', 'charge' => 'ch_9', 'status' => 'failed'])->assertOk();

        $this->assertCount(2, $this->channel()->messages);
        foreach (['re_1', 'ch_1', 'FTDK-000001'] as $part) {
            $this->assertStringContainsString($part, $this->channel()->messages[0]);
        }
        $this->assertStringNotContainsString('kreditinė', $this->channel()->messages[1]);
        $this->assertSame(1, $this->credits()->count());
    }

    public function test_the_alert_names_documents_and_no_personal_data(): void
    {
        $this->refunds('ch_1', 'in_1', [new StripeRefund('re_1', 1990)]);

        $this->refunded('ch_1')->assertOk();

        $message = $this->channel()->messages[0];
        foreach (['re_1', 'ch_1', 'FTDK-000001', $this->invoice->full_number] as $part) {
            $this->assertStringContainsString($part, $message);
        }
        foreach (['Ona', 'jonas@example.test', '123456789'] as $personal) {
            $this->assertStringNotContainsString($personal, $message);
        }
    }

    public function test_a_stripe_failure_makes_the_event_retry(): void
    {
        $this->refunds('ch_1', 'in_1', [new StripeRefund('re_1', 1990)]);
        $this->gateway->fails = true;
        $this->refunded('ch_1', 'evt_a')->assertStatus(500);
        $this->assertSame(0, $this->credits()->count());

        $this->gateway->fails = false;
        $this->refunded('ch_1', 'evt_a')->assertOk();
        $this->assertSame(1, $this->credits()->count());
    }

    public function test_a_credit_note_stays_after_the_account_is_deleted_and_cannot_be_changed(): void
    {
        $credit = app(InvoiceIssuer::class)->credit($this->invoice, new StripeRefund('re_1', 1990));
        $this->assertNotNull($credit);

        $this->assertThrows(fn () => $credit->forceFill(['amount_gross' => 1])->save());
        $this->assertThrows(fn () => $credit->delete());
        $this->assertSame(1990, $credit->fresh()?->amount_gross);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function badRefunds(): array
    {
        return ['more than the invoice' => [1991, 'EUR'], 'nothing' => [0, 'EUR'], 'negative' => [-5, 'EUR'], 'another currency' => [100, 'USD']];
    }

    #[DataProvider('badRefunds')]
    public function test_a_refund_that_does_not_fit_is_refused_and_uses_no_number(int $cents, string $currency): void
    {
        $this->assertThrows(fn () => app(InvoiceIssuer::class)->credit($this->invoice, new StripeRefund('re_1', $cents, $currency)), InvalidArgumentException::class);

        $this->assertSame(0, $this->credits()->count());
        $this->assertNull(DB::table('document_sequences')->where('series', 'FTDK')->value('next_number'));
    }

    public function test_partial_refunds_together_never_exceed_the_invoice_and_a_credit_note_is_not_credited(): void
    {
        $issuer = app(InvoiceIssuer::class);
        $credit = $issuer->credit($this->invoice, new StripeRefund('re_1', 1000));
        $this->assertNotNull($credit);

        $this->assertThrows(fn () => $issuer->credit($this->invoice, new StripeRefund('re_2', 991)), InvalidArgumentException::class);
        $this->assertThrows(fn () => $issuer->credit($credit, new StripeRefund('re_3', 1)), InvalidArgumentException::class);
        $this->assertNotNull($issuer->credit($this->invoice, new StripeRefund('re_2', 990)));
    }

    public function test_the_adapter_drops_failed_refunds_and_puts_the_oldest_first(): void
    {
        $refund = fn (string $id, string $status): array => ['id' => $id, 'amount' => 100, 'currency' => 'eur', 'status' => $status];

        $found = StripePaymentGateway::chargeRefunds('in_1', [$refund('re_3', 'pending'), $refund('re_2', 'failed'), $refund('re_c', 'canceled'), $refund('re_1', 'succeeded')]);

        $this->assertSame('in_1', $found->stripeInvoiceId);
        $this->assertEquals([new StripeRefund('re_1', 100), new StripeRefund('re_3', 100)], $found->refunds);
        $this->assertNull(StripePaymentGateway::chargeRefunds(null, [])->stripeInvoiceId);
    }

    /**
     * @param  list<StripeRefund>  $refunds
     */
    private function refunds(string $chargeId, ?string $invoiceId, array $refunds): void
    {
        $this->gateway->chargeRefunds[$chargeId] = new ChargeRefunds($invoiceId, $refunds);
    }

    /**
     * Kaip tikras įvykis: mokėjimas be grąžinimų sąrašo ir be sąskaitos.
     *
     * @return TestResponse<Response>
     */
    private function refunded(string $chargeId, ?string $eventId = null, ?string $intent = null): TestResponse
    {
        return $this->stripeEvent('charge.refunded', ['id' => $chargeId, 'object' => 'charge', 'payment_intent' => $intent, 'billing_details' => ['email' => 'jonas@example.test']], $eventId);
    }

    /**
     * @return Builder<Invoice>
     */
    private function credits(): Builder
    {
        return Invoice::query()->where('kind', InvoiceKind::CreditNote);
    }

    private function channel(): FakeAlertChannel
    {
        $channel = app(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel;
    }
}
