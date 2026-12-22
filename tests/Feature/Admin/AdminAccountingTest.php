<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Services\PaymentGateway;
use App\Services\StripePaymentGateway;
use App\Support\BalanceEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\TestWith;
use Stripe\ApiRequestor;
use Stripe\HttpClient\CurlClient;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakePaymentGateway;
use Tests\Support\InvoiceFixtures;
use Tests\Support\RecordedStripe;
use Tests\TestCase;

/**
 * D-477, D-490: mėnesio CSV buhalterijai (mūsų dokumentai, Stripe mokesčiai ir išmokėjimai) ir „atvedė“ paskyroje.
 */
class AdminAccountingTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;

    private FakeAlertChannel $channel;

    private FakePaymentGateway $stripe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
        $this->stripe = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->stripe);
        $this->travelTo(Carbon::parse('2027-04-05 10:00:15', 'UTC'));
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(CurlClient::instance());

        parent::tearDown();
    }

    // ------------------------------------------------------------ CSV

    public function test_the_csv_has_our_documents_and_the_stripe_money_of_that_month(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['referred_by' => 'Viktorija'])->save();
        $invoice = InvoiceFixtures::invoice($account, ['full_number' => 'FTD-000001', 'stripe_invoice_id' => 'in_1', 'stripe_charge_id' => null, 'buyer_type' => 'company', 'buyer_name' => 'UAB „Kadras; ir Ko“',
            'buyer_company_code' => '000000000', 'buyer_vat_code' => 'LT000000000', 'buyer_address' => 'Pavyzdžio g. 1']);
        InvoiceFixtures::invoice(null, ['kind' => 'credit_note', 'series' => 'FTDK', 'full_number' => 'FTDK-000001', 'credits_invoice_id' => $invoice->id, 'stripe_invoice_id' => null,
            'stripe_refund_id' => 're_1', 'amount_net' => 500, 'amount_gross' => 500, 'issued_at' => '2027-03-05 10:00:00']);
        $this->stripe->balance = [
            new BalanceEntry('charge', $this->at('2027-03-02 10:00'), 1990, 55, 1935, 'EUR', 'ch_1', 'in_1'),
            new BalanceEntry('refund', $this->at('2027-03-05 10:00'), -500, 0, -500, 'EUR', 're_1'),
            new BalanceEntry('payout', $this->at('2027-03-09 00:00'), -1435, 0, -1435, 'EUR', 'po_1'),
            new BalanceEntry('stripe_fee', $this->at('2027-03-31 20:00'), -120, 0, -120, 'EUR', null),
            new BalanceEntry('adjustment', $this->at('2027-03-31 20:30'), -1990, 2000, -3990, 'EUR', 'dp_1', 'in_1'),
        ];
        $this->signInAs(AdminRole::Owner);

        $response = $this->export('2027-03')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->assertDownload('ftdsk-2027-03.csv');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        [$header, $first, $credit, $charge, $refund, $payout, $fee, $dispute] = $this->rows($response);

        $this->assertSame(['Eilutė', 'Data', 'Dokumentas', 'Taiso dokumentą', 'Pirkėjas', 'Įmonės kodas', 'PVM kodas', 'Adresas', 'Šalis', 'Laikotarpis nuo', 'Laikotarpis iki',
            'Suma be PVM', 'PVM', 'Suma', 'Stripe suma', 'Stripe mokestis', 'Stripe į balansą', 'Valiuta', 'Stripe ID', 'Atvedė'], $header);
        $this->assertSame(['Sąskaita faktūra', '2027-03-02', 'FTD-000001', '', 'UAB „Kadras; ir Ko“', '000000000', 'LT000000000', 'Pavyzdžio g. 1', 'LT', '2027-03-02', '2027-04-01',
            '19,90', '0,00', '19,90', '', '', '', 'EUR', 'in_1', 'Viktorija'], $first);
        $this->assertSame(['FTDK-000001', 'FTD-000001', '-5,00', '-5,00', 're_1', ''], [$credit[2], $credit[3], $credit[11], $credit[13], $credit[18], $credit[19]]);
        $this->assertSame(['Stripe: mokėjimas', '2027-03-02', 'FTD-000001', '', '19,90', '0,55', '19,35', 'EUR', 'ch_1', 'Viktorija'],
            [$charge[0], $charge[1], $charge[2], $charge[13], $charge[14], $charge[15], $charge[16], $charge[17], $charge[18], $charge[19]]);
        $this->assertSame(['Stripe: grąžinimas', 'FTDK-000001', '-5,00'], [$refund[0], $refund[2], $refund[14]]);
        $this->assertSame(['Stripe: išmokėjimas į banką', '', '-14,35', 'po_1'], [$payout[0], $payout[2], $payout[14], $payout[18]]);
        $this->assertSame(['Stripe: atskiras mokestis', '2027-03-31', '0,00', '1,20', '-1,20', ''], [$fee[0], $fee[1], $fee[14], $fee[15], $fee[16], $fee[18]]);
        $this->assertSame(['Stripe: ginčas arba koregavimas', 'FTD-000001', '-19,90', '20,00', 'Viktorija'], [$dispute[0], $dispute[2], $dispute[14], $dispute[15], $dispute[19]]);
    }

    public function test_the_month_is_counted_in_vilnius_time(): void
    {
        foreach (['2027-02-28 21:59:59' => 'FTD-FEB', '2027-02-28 22:00:00' => 'FTD-FIRST', '2027-03-31 20:59:59' => 'FTD-LAST', '2027-03-31 21:00:00' => 'FTD-APR'] as $at => $number) {
            InvoiceFixtures::invoice(null, ['full_number' => $number, 'issued_at' => $at]);
        }
        $this->signInAs(AdminRole::Owner);

        $rows = $this->rows($this->export('2027-03')->assertOk());

        $this->assertSame(['Dokumentas', 'FTD-FIRST', 'FTD-LAST'], array_column($rows, 2));
        $this->assertSame([['2027-02-28 22:00:00', '2027-03-31 21:00:00']], $this->stripe->balancePeriods);
    }

    public function test_a_cell_cannot_become_a_formula(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['referred_by' => '@SUM(A1)'])->save();
        InvoiceFixtures::invoice($account, ['buyer_name' => '=HYPERLINK("https://evil.test")', 'buyer_address' => "\t+1"]);
        $this->signInAs(AdminRole::Owner);

        $row = $this->rows($this->export('2027-03')->assertOk())[1];

        $this->assertSame(['\'=HYPERLINK("https://evil.test")', "'\t+1", "'@SUM(A1)"], [$row[4], $row[7], $row[19]]);
    }

    public function test_the_export_is_logged_and_the_operator_is_told_without_personal_data(): void
    {
        $admin = $this->signInAs(AdminRole::Owner);
        $this->export('2027-03')->assertOk();

        $entry = ActionLogEntry::query()->where('action', LoggedAction::AccountingExported->value)->sole();
        $this->assertSame([$admin->id, $admin->id, ['month' => '2027-03']], [$entry->actor_id, $entry->target_id, $entry->meta]);
        $this->assertSame('ftdsk admin: export_accounting by admin '.$admin->id.', admin '.$admin->id.'.', $this->channel->messages[count($this->channel->messages) - 1]);
    }

    public function test_when_stripe_does_not_answer_there_is_no_half_file(): void
    {
        $this->signInAs(AdminRole::Owner);
        $this->stripe->fails = true;

        $this->export('2027-03')->assertRedirect(route('admin.accounting'))->assertSessionHasErrors(['month' => __('admin.accounting.stripe_failed')]);

        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::AccountingExported->value)->count());
    }

    #[TestWith(['2027-13'])]
    #[TestWith(['2027-05'])]
    #[TestWith(['2026-11'])]
    #[TestWith(['kovas'])]
    #[TestWith([''])]
    public function test_a_wrong_month_is_refused(string $month): void
    {
        $this->signInAs(AdminRole::Owner);

        $this->export($month)->assertRedirect(route('admin.accounting'))->assertSessionHasErrors(['month' => __('admin.accounting.bad_month')]);
        $this->assertSame([], $this->stripe->balancePeriods);
    }

    public function test_the_current_month_is_marked_and_a_broken_field_does_not_break_the_page(): void
    {
        $this->signInAs(AdminRole::Owner);
        $this->export('2027-04')->assertOk()->assertDownload('ftdsk-2027-04-nepilnas.csv');

        $this->post(route('admin.accounting.export'), ['month' => ['x'], 'code' => $this->code()])->assertSessionHasErrors('month');
        $this->get(route('admin.accounting'))->assertOk();
    }

    public function test_support_does_not_get_the_file(): void
    {
        $this->signInAs(AdminRole::Support);
        $this->get(route('admin.accounting'))->assertOk()->assertDontSee('name="month"', false);
        $this->export('2027-03')->assertForbidden();
        $this->assertSame([], $this->stripe->balancePeriods);
    }

    public function test_the_owner_needs_a_fresh_code(): void
    {
        $this->signInAs(AdminRole::Owner);
        $this->get(route('admin.accounting'))->assertOk()->assertSee('name="month"', false)->assertSee('value="2027-03"', false);
        $this->export('2027-03', '000000')->assertRedirect(route('admin.accounting'))->assertSessionHasErrors('code');
        $this->assertSame([], $this->stripe->balancePeriods);
    }

    // ------------------------------------------------------------ Stripe

    public function test_the_adapter_reads_the_balance_of_the_period(): void
    {
        $row = fn (string $type, int $amount, int $fee, array $source): array => ['id' => 'txn_'.$source['id'], 'object' => 'balance_transaction', 'type' => $type,
            'created' => 1803981600, 'amount' => $amount, 'fee' => $fee, 'net' => $amount - $fee, 'currency' => 'eur', 'source' => $source];
        $stripe = new RecordedStripe([
            'get /v1/balance_transactions' => ['object' => 'list', 'has_more' => false, 'url' => '/v1/balance_transactions', 'data' => [
                $row('payout', -1435, 0, ['id' => 'po_1', 'object' => 'payout']),
                $row('adjustment', -1990, 2000, ['id' => 'dp_1', 'object' => 'dispute', 'charge' => 'ch_1', 'payment_intent' => 'pi_1']),
                $row('refund', -500, 0, ['id' => 're_1', 'object' => 'refund', 'charge' => 'ch_1', 'payment_intent' => 'pi_1']),
                $row('charge', 1990, 55, ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_1']),
            ]],
            'get /v1/invoice_payments' => ['object' => 'list', 'has_more' => false, 'url' => '/v1/invoice_payments', 'data' => [['id' => 'inpay_1', 'object' => 'invoice_payment', 'invoice' => 'in_1']]],
        ]);
        ApiRequestor::setHttpClient($stripe);

        $entries = (new StripePaymentGateway('sk_test_example'))->balanceEntries(Carbon::createFromTimestamp(1803852000), Carbon::createFromTimestamp(1806526800));

        // Stripe grąžina nuo naujausių, ataskaita – nuo seniausių.
        $this->assertEquals([
            new BalanceEntry('charge', 1803981600, 1990, 55, 1935, 'EUR', 'ch_1', 'in_1'),
            new BalanceEntry('refund', 1803981600, -500, 0, -500, 'EUR', 're_1'),
            new BalanceEntry('adjustment', 1803981600, -1990, 2000, -3990, 'EUR', 'dp_1', 'in_1'),
            new BalanceEntry('payout', 1803981600, -1435, 0, -1435, 'EUR', 'po_1'),
        ], $entries);
        $this->assertSame(['gte' => 1803852000, 'lte' => 1806526799], $stripe->requests[0]['params']['created']);
        $this->assertSame(['data.source'], $stripe->requests[0]['params']['expand']);
    }

    public function test_the_refunds_of_a_charge_come_with_the_stripe_invoice(): void
    {
        ApiRequestor::setHttpClient(new RecordedStripe([
            'get /v1/charges/ch_1' => ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_1'],
            'get /v1/invoice_payments' => ['object' => 'list', 'has_more' => false, 'url' => '/v1/invoice_payments', 'data' => [['id' => 'inpay_1', 'object' => 'invoice_payment', 'invoice' => 'in_1']]],
            'get /v1/refunds' => ['object' => 'list', 'has_more' => false, 'url' => '/v1/refunds', 'data' => [['id' => 're_1', 'object' => 'refund', 'amount' => 500, 'currency' => 'eur', 'status' => 'succeeded']]],
        ]));

        $found = (new StripePaymentGateway('sk_test_example'))->refundsOfCharge('ch_1');

        $this->assertSame('in_1', $found->stripeInvoiceId);
        $this->assertSame(['re_1'], array_column($found->refunds, 'id'));
    }

    // ------------------------------------------------------------ „atvedė“

    public function test_the_owner_writes_who_referred_the_account_and_the_log_has_no_name(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Owner);
        $save = fn (string $name): TestResponse => $this->post(route('admin.accounts.terms', ['id' => $account->id]), ['plan' => 'free', 'referred_by' => $name, 'code' => $this->code()]);

        $save('  Viktorija ')->assertSessionHas('admin_terms_changed');
        $this->assertSame('Viktorija', $account->refresh()->referred_by);
        $this->assertSame(['referred_changed' => true], ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->sole()->meta);
        $this->get('/admin/accounts/'.$account->id)->assertOk()->assertSee('value="Viktorija"', false);

        $save('Viktorija')->assertSessionHasErrors('terms');
        $save(str_repeat('a', 101))->assertSessionHasErrors(['referred_by' => __('admin.terms.bad.referred_by')]);
        // Sena atidaryta kortelė be šio lauko vardo neištrina.
        $this->post(route('admin.accounts.terms', ['id' => $account->id]), ['plan' => 'free', 'max_devices' => 4, 'code' => $this->code()])->assertSessionHas('admin_terms_changed');
        $this->assertSame('Viktorija', $account->refresh()->referred_by);
        $this->post(route('admin.accounts.terms', ['id' => $account->id]), ['plan' => 'free', 'max_devices' => 4, 'referred_by' => '', 'code' => $this->code()])->assertSessionHas('admin_terms_changed');
        $this->assertNull($account->refresh()->referred_by);
    }

    // ------------------------------------------------------------ pagalbininkai

    private function at(string $time): int
    {
        return Carbon::parse($time, 'UTC')->getTimestamp();
    }

    /**
     * @return TestResponse<Response>
     */
    private function export(string $month, ?string $code = null): TestResponse
    {
        return $this->from(route('admin.accounting'))->post(route('admin.accounting.export'), ['month' => $month, 'code' => $code ?? $this->code()]);
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<list<string>>
     */
    private function rows(TestResponse $response): array
    {
        $csv = (string) $response->getContent();
        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $file = fopen('php://memory', 'r+b');
        $this->assertIsResource($file);
        fwrite($file, substr($csv, 3));
        rewind($file);
        $rows = [];
        while (is_array($row = fgetcsv($file, null, ';', '"', ''))) {
            $rows[] = array_map(strval(...), $row);
        }

        return $rows;
    }

    private function signInAs(AdminRole $role): Admin
    {
        $admin = Admin::findByEmail(self::ADMIN_EMAIL) ?? $this->createAdmin(self::ADMIN_EMAIL);
        $admin->role = $role;
        $admin->save();
        $this->loginAsAdmin(self::ADMIN_EMAIL)->assertRedirect('/admin');
        $this->travel(30)->seconds();

        return $admin;
    }

    private function code(): string
    {
        $code = TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp());
        $this->travel(30)->seconds();

        return $code;
    }
}
