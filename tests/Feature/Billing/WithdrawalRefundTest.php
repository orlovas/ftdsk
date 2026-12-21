<?php

namespace Tests\Feature\Billing;

use App\Exceptions\PaymentGatewayFailed;
use App\Services\StripePaymentGateway;
use App\Support\FirstPayment;
use App\Support\WithdrawalOffer;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\CurlClient;
use Tests\Support\RecordedStripe;
use Tests\TestCase;

/**
 * Kiek ir kaip grąžinama atsisakius per 14 dienų (D-463, D-490, ToS 12.2): suma pagal dienas ir tikrasis adapteris su įrašytais
 * Stripe atsakymais. Tinklo nėra.
 */
class WithdrawalRefundTest extends TestCase
{
    private const string PAID = '2027-04-12 09:00:00';

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(CurlClient::instance());

        parent::tearDown();
    }

    // ------------------------------------------------------------ sumos

    /**
     * @return array<string, array{int, string, string, int|null}> sumokėta centais, laikotarpio pabaiga, kada atsisako, grąžinama (null – nebegalima)
     */
    public static function amounts(): array
    {
        $month = '2027-05-12 09:00:00';
        $year = '2028-04-11 09:00:00';

        return [
            'month, the same minute' => [1990, $month, '2027-04-12 09:00:00', 1990],
            'month, one second before the first full day' => [1990, $month, '2027-04-13 08:59:59', 1990],
            'month, one full day' => [1990, $month, '2027-04-13 09:00:00', 1924],
            'month, five days' => [1990, $month, '2027-04-17 09:00:00', 1659],
            'month, ten days' => [1990, $month, '2027-04-22 09:00:00', 1327],
            'month, fourteen days' => [1990, $month, '2027-04-26 09:00:00', 1062],
            'month, the last second of the last day in Vilnius' => [1990, $month, '2027-04-26 20:59:59', 1062],
            'month, too late' => [1990, $month, '2027-04-26 21:00:00', null],
            'year, the same day' => [19900, $year, '2027-04-12 20:00:00', 19900],
            'year, one day' => [19900, $year, '2027-04-13 09:00:00', 19846],
            'year, five days' => [19900, $year, '2027-04-17 09:00:00', 19628],
            'year, fourteen days' => [19900, $year, '2027-04-26 09:00:00', 19137],
            'an exact share is not rounded up' => [3000, $month, '2027-04-13 09:00:00', 2900],
        ];
    }

    #[DataProvider('amounts')]
    public function test_the_refund_is_the_unused_share_rounded_in_the_clients_favour(int $paid, string $end, string $now, ?int $refund): void
    {
        $this->assertSame($refund, WithdrawalOffer::after(self::payment($paid, $end), Carbon::parse($now, 'UTC'))?->refundCents);
    }

    public function test_what_was_already_refunded_is_taken_off(): void
    {
        $payment = self::payment(1990, '2027-05-12 09:00:00');
        $now = Carbon::parse('2027-04-17 09:00:00', 'UTC');

        $this->assertSame(1159, WithdrawalOffer::after($payment, $now, 500)?->refundCents);
        $this->assertNull(WithdrawalOffer::after($payment, $now, 1659));
    }

    // ------------------------------------------------------------ Stripe adapteris be tinklo

    public function test_the_first_payment_is_the_earliest_paid_invoice_above_zero(): void
    {
        $first = StripePaymentGateway::earliestPayment([
            self::stripeInvoice('in_renewal', 1990, '2027-05-12 09:00:00'),
            self::stripeInvoice('in_first', 1990, '2027-04-12 09:00:00'),
            self::stripeInvoice('in_trial', 0, '2027-03-20 09:00:00'),
        ]);

        $this->assertNotNull($first);
        $this->assertSame(['in_first', 1990, Carbon::parse('2027-04-12 09:00:00', 'UTC')->getTimestamp()], [$first->stripeInvoiceId, $first->amountCents, $first->paidAt]);
        $this->assertSame(30 * 86400, $first->periodEnd - $first->periodStart);
        $this->assertNull(StripePaymentGateway::earliestPayment([self::stripeInvoice('in_trial', 0, '2027-03-20 09:00:00')]));
    }

    public function test_a_paid_invoice_without_a_payment_time_is_an_error_not_a_guess(): void
    {
        $invoice = self::stripeInvoice('in_1', 1990, '2027-04-12 09:00:00');
        unset($invoice['status_transitions']);

        $this->expectException(PaymentGatewayFailed::class);
        StripePaymentGateway::earliestPayment([$invoice]);
    }

    public function test_a_withdrawal_refund_is_recognised_by_its_metadata(): void
    {
        $refund = ['id' => 're_1', 'amount' => 100, 'currency' => 'eur', 'status' => 'succeeded'];

        $this->assertSame('sub_1', StripePaymentGateway::chargeRefunds('in_1', [$refund + ['metadata' => ['withdrawn_subscription' => 'sub_1']]])->refunds[0]->withdrawnSubscriptionId);
        $this->assertNull(StripePaymentGateway::chargeRefunds('in_1', [$refund + ['metadata' => []]])->refunds[0]->withdrawnSubscriptionId);
    }

    public function test_the_refund_goes_to_the_payment_of_the_invoice_with_the_mark_and_a_key(): void
    {
        $stripe = $this->stripe([], 'pending');

        $this->refund();

        $this->assertSame(['invoice' => 'in_1', 'status' => 'paid', 'limit' => 1], $stripe->requests[0]['params']);
        $created = $stripe->created();
        $this->assertSame(['payment_intent' => 'pi_1', 'amount' => 1659, 'reason' => 'requested_by_customer', 'metadata' => ['withdrawn_subscription' => 'sub_1']], $created[0]['params']);
        $this->assertContains('Idempotency-Key: ftdsk-withdrawal-in_1-1659-0', $created[0]['headers']);
    }

    public function test_a_marked_refund_is_not_repeated_but_another_one_does_not_count(): void
    {
        $stripe = $this->stripe([['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'metadata' => ['withdrawn_subscription' => 'sub_1']]], 'succeeded');
        $this->refund();
        $this->assertSame([], $stripe->created());

        $stripe = $this->stripe([['id' => 're_2', 'object' => 'refund', 'status' => 'succeeded', 'metadata' => []]], 'succeeded');
        $this->refund();
        $this->assertCount(1, $stripe->created());
    }

    public function test_a_failed_refund_is_an_error_and_the_next_try_uses_another_key(): void
    {
        $this->stripe([], 'failed');
        $this->assertThrows(fn () => $this->refund(), PaymentGatewayFailed::class);

        $stripe = $this->stripe([['id' => 're_1', 'object' => 'refund', 'status' => 'failed', 'metadata' => ['withdrawn_subscription' => 'sub_1']]], 'succeeded');
        $this->refund();
        $this->assertContains('Idempotency-Key: ftdsk-withdrawal-in_1-1659-1', $stripe->created()[0]['headers']);
    }

    private function refund(): void
    {
        (new StripePaymentGateway('sk_test_x'))->refundWithdrawal('in_1', 1659, 'sub_1');
    }

    /**
     * @param  list<array<string, mixed>>  $refunds  jau esantys mokėjimo grąžinimai
     */
    private function stripe(array $refunds, string $createdStatus): RecordedStripe
    {
        $stripe = new RecordedStripe([
            'get /v1/invoice_payments' => ['object' => 'list', 'url' => '/v1/invoice_payments', 'has_more' => false, 'data' => [['id' => 'inpay_1', 'object' => 'invoice_payment', 'payment' => ['type' => 'payment_intent', 'payment_intent' => 'pi_1']]]],
            'get /v1/refunds' => ['object' => 'list', 'url' => '/v1/refunds', 'has_more' => false, 'data' => $refunds],
            'post /v1/refunds' => ['id' => 're_new', 'object' => 'refund', 'status' => $createdStatus],
        ]);
        ApiRequestor::setHttpClient($stripe);

        return $stripe;
    }

    private static function payment(int $cents, string $end): FirstPayment
    {
        $paid = Carbon::parse(self::PAID, 'UTC')->getTimestamp();

        return new FirstPayment('in_1', $cents, $paid, $paid, Carbon::parse($end, 'UTC')->getTimestamp());
    }

    /**
     * @return array<string, mixed>
     */
    private static function stripeInvoice(string $id, int $cents, string $paidAt): array
    {
        $at = Carbon::parse($paidAt, 'UTC')->getTimestamp();

        return [
            'id' => $id, 'amount_paid' => $cents, 'currency' => 'eur', 'status_transitions' => ['paid_at' => $at],
            'lines' => ['data' => [['parent' => ['type' => 'subscription_item_details'], 'period' => ['start' => $at, 'end' => $at + 30 * 86400]]]],
        ];
    }
}
