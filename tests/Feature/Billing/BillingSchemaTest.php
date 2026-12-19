<?php

namespace Tests\Feature\Billing;

use App\Enums\Plan;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Models\StripeEvent;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InvoiceFixtures;
use Tests\TestCase;

/**
 * docs/billing.md (D-478): lentelės ir stulpeliai tokie, kaip patvirtinta; schemos keitimas – vėl klausimas Sergej.
 */
class BillingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounts_have_the_billing_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('accounts', [
            'stripe_customer_id', 'stripe_subscription_id', 'subscription_interval', 'subscription_status',
            'subscription_cancel_at', 'price_locked_until', 'payment_disputed_at', 'referred_by',
        ]));
    }

    public function test_the_new_tables_have_the_agreed_columns(): void
    {
        $this->assertSame(
            ['account_id', 'buyer_type', 'name', 'company_code', 'vat_code', 'address', 'country', 'terms_accepted_at', 'terms_version', 'immediate_start_at', 'created_at', 'updated_at'],
            Schema::getColumnListing('billing_profiles'),
        );
        $this->assertSame(['series', 'next_number'], Schema::getColumnListing('document_sequences'));
        $this->assertSame(['id', 'type', 'received_at', 'processed_at'], Schema::getColumnListing('stripe_events'));
        $this->assertSame([
            'id', 'kind', 'series', 'number', 'full_number', 'account_id', 'credits_invoice_id', 'issued_at', 'service_from', 'service_to',
            'interval', 'buyer_type', 'buyer_name', 'buyer_company_code', 'buyer_vat_code', 'buyer_address', 'buyer_country', 'buyer_email',
            'currency', 'amount_net', 'vat_rate_bp', 'vat_amount', 'amount_gross', 'stripe_invoice_id', 'stripe_charge_id', 'stripe_refund_id',
            'pdf_path', 'pdf_sha256', 'created_at',
        ], Schema::getColumnListing('invoices'));
        $this->assertFalse(Schema::hasColumn('invoices', 'updated_at'), 'Išduotas dokumentas nesikeičia: updated_at nėra.');
    }

    public function test_the_invoice_lookup_indexes_exist(): void
    {
        $indexes = collect(Schema::getIndexes('invoices'));
        $columns = fn (array $on): bool => $indexes->contains(fn (array $index): bool => $index['columns'] === $on);

        $this->assertTrue($columns(['account_id', 'issued_at']), 'Kabinetas ir CSV ieško pagal paskyrą ir datą.');
        $this->assertTrue($columns(['issued_at']), 'Mėnesio CSV ieško pagal datą.');
        $this->assertTrue($columns(['kind', 'series', 'number']));
    }

    public function test_no_card_data_has_a_column(): void
    {
        foreach (['billing_profiles', 'invoices', 'stripe_events'] as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                $this->assertDoesNotMatchRegularExpression('/(^|_)(card|pan|cvc|cvv|iban|expiry)(_|$)/i', $column, "$table.$column");
            }
        }
    }

    public function test_the_stripe_ids_of_an_account_are_unique(): void
    {
        $this->account(['stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1']);
        $this->account();
        $this->account();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->account(['stripe_customer_id' => 'cus_1']);
    }

    public function test_a_stripe_subscription_id_cannot_belong_to_two_accounts(): void
    {
        $this->account(['stripe_subscription_id' => 'sub_1']);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->account(['stripe_subscription_id' => 'sub_1']);
    }

    public function test_a_document_number_is_unique_within_its_kind_and_series(): void
    {
        InvoiceFixtures::invoice(null, ['number' => 7, 'full_number' => 'FTD-000007']);

        $this->expectException(UniqueConstraintViolationException::class);
        InvoiceFixtures::invoice(null, ['number' => 7, 'full_number' => 'FTD-OTHER']);
    }

    public function test_the_printed_number_is_unique(): void
    {
        InvoiceFixtures::invoice(null, ['full_number' => 'FTD-000001']);

        $this->expectException(UniqueConstraintViolationException::class);
        InvoiceFixtures::invoice(null, ['full_number' => 'FTD-000001', 'number' => 99]);
    }

    public function test_the_same_number_may_exist_in_another_series(): void
    {
        InvoiceFixtures::invoice(null, ['number' => 1, 'full_number' => 'FTD-000001']);
        $credit = InvoiceFixtures::invoice(null, ['kind' => 'credit_note', 'series' => 'FTDK', 'number' => 1, 'full_number' => 'FTDK-000001']);

        $this->assertSame(2, Invoice::query()->count());
        $this->assertSame('FTDK-000001', $credit->full_number);
    }

    public function test_one_stripe_invoice_gives_one_of_our_invoices(): void
    {
        InvoiceFixtures::invoice(null, ['stripe_invoice_id' => 'in_1']);

        $this->expectException(UniqueConstraintViolationException::class);
        InvoiceFixtures::invoice(null, ['stripe_invoice_id' => 'in_1']);
    }

    public function test_documents_without_a_stripe_invoice_id_do_not_collide(): void
    {
        InvoiceFixtures::invoice(null, ['stripe_invoice_id' => null, 'stripe_refund_id' => null]);
        InvoiceFixtures::invoice(null, ['stripe_invoice_id' => null, 'stripe_refund_id' => null]);

        $this->assertSame(2, Invoice::query()->count());
    }

    public function test_a_refund_gives_one_credit_note(): void
    {
        $invoice = InvoiceFixtures::invoice();
        InvoiceFixtures::invoice(null, ['kind' => 'credit_note', 'series' => 'FTDK', 'credits_invoice_id' => $invoice->id, 'stripe_invoice_id' => null, 'stripe_refund_id' => 're_1']);

        $this->expectException(UniqueConstraintViolationException::class);
        InvoiceFixtures::invoice(null, ['kind' => 'credit_note', 'series' => 'FTDK', 'credits_invoice_id' => $invoice->id, 'stripe_invoice_id' => null, 'stripe_refund_id' => 're_1']);
    }

    public function test_an_invoice_with_a_credit_note_cannot_be_removed_from_the_database(): void
    {
        $invoice = InvoiceFixtures::invoice();
        InvoiceFixtures::invoice(null, ['kind' => 'credit_note', 'series' => 'FTDK', 'credits_invoice_id' => $invoice->id, 'stripe_invoice_id' => null]);

        $this->expectException(QueryException::class);
        DB::table('invoices')->where('id', $invoice->id)->delete();
    }

    public function test_the_billing_profile_goes_with_the_account_but_the_invoice_stays(): void
    {
        $account = $this->account();
        $this->profile($account);
        $invoice = InvoiceFixtures::invoice($account);

        $account->delete();

        $this->assertSame(0, BillingProfile::query()->count(), 'Profilis – duomenys kitiems sąskaitoms: eina su paskyra.');
        $kept = Invoice::query()->findOrFail($invoice->id);
        $this->assertNull($kept->account_id, 'D-480: dokumentas lieka, ryšys su paskyra nutrūksta.');
        $this->assertSame('Jonas Jonaitis', $kept->buyer_name, 'Pirkėjo rekvizitai – sąskaitoje, ne profilyje.');
        $this->assertSame('jonas@example.test', $kept->buyer_email);
        $this->assertSame('FTD-'.sprintf('%06d', $kept->number), $kept->full_number);
    }

    public function test_a_billing_profile_is_one_per_account(): void
    {
        $account = $this->account();
        $this->profile($account);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->profile($account);
    }

    public function test_a_stripe_event_id_is_recorded_once(): void
    {
        StripeEvent::query()->create(['id' => 'evt_1', 'type' => 'invoice.paid', 'received_at' => Carbon::now()]);

        $this->expectException(UniqueConstraintViolationException::class);
        StripeEvent::query()->create(['id' => 'evt_1', 'type' => 'invoice.paid', 'received_at' => Carbon::now()]);
    }

    public function test_a_stripe_event_keeps_no_body(): void
    {
        $event = StripeEvent::query()->create(['id' => 'evt_2', 'type' => 'charge.dispute.created', 'received_at' => Carbon::now()]);

        $this->assertNull($event->fresh()->processed_at);
        $this->assertSame(['id', 'type', 'received_at', 'processed_at'], array_keys($event->fresh()->getAttributes()));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function account(array $attributes = []): Account
    {
        $account = new Account(['plan' => Plan::Plus]);
        $account->forceFill($attributes);
        $account->save();

        return $account;
    }

    private function profile(Account $account): BillingProfile
    {
        $profile = new BillingProfile;
        $profile->forceFill(['account_id' => $account->id, 'buyer_type' => 'person', 'name' => 'Jonas Jonaitis', 'country' => 'LT']);
        $profile->save();

        return $profile;
    }
}
