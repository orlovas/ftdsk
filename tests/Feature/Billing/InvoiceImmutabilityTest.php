<?php

namespace Tests\Feature\Billing;

use App\Enums\Plan;
use App\Exceptions\InvoiceIsImmutable;
use App\Models\Account;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Support\InvoiceFixtures;
use Tests\TestCase;

/**
 * D-276: išduotas dokumentas nesikeičia. Vienintelis leidžiamas pokytis – pdf_path ir pdf_sha256 iš null į reikšmę, vieną kartą.
 */
class InvoiceImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    private const string SHA = 'a3f1c0d2b4e6f8091a2b3c4d5e6f708192a3b4c5d6e7f8091a2b3c4d5e6f7081';

    public function test_a_stored_invoice_cannot_be_edited(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $invoice->buyer_name = 'Kitas Pirkėjas';

        try {
            $invoice->save();
            $this->fail('Išduotos sąskaitos pakeisti negalima.');
        } catch (InvoiceIsImmutable) {
            // laukiama
        }

        $this->assertSame('Jonas Jonaitis', Invoice::query()->findOrFail($invoice->id)->buyer_name);
    }

    public function test_the_amounts_cannot_be_edited(): void
    {
        $invoice = InvoiceFixtures::invoice();

        foreach (['amount_net' => 1, 'vat_amount' => 5, 'amount_gross' => 6, 'vat_rate_bp' => 2100, 'issued_at' => '2028-01-01 00:00:00'] as $column => $value) {
            $fresh = Invoice::query()->findOrFail($invoice->id);
            $fresh->{$column} = $value;

            try {
                $fresh->save();
                $this->fail("$column pakeisti negalima.");
            } catch (InvoiceIsImmutable) {
                // laukiama
            }
        }

        $stored = Invoice::query()->findOrFail($invoice->id);
        $this->assertSame(1990, $stored->amount_net);
        $this->assertSame(0, $stored->vat_rate_bp);
    }

    public function test_the_pdf_is_attached_once(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $this->assertNull($invoice->pdf_path);

        $invoice->attachPdf('invoices/2027/FTD-000001.pdf', self::SHA);

        $stored = Invoice::query()->findOrFail($invoice->id);
        $this->assertSame('invoices/2027/FTD-000001.pdf', $stored->pdf_path);
        $this->assertSame(self::SHA, $stored->pdf_sha256);
    }

    public function test_the_pdf_cannot_be_replaced(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $invoice->attachPdf('invoices/a.pdf', self::SHA);

        $again = Invoice::query()->findOrFail($invoice->id);

        try {
            $again->attachPdf('invoices/b.pdf', str_repeat('b', 64));
            $this->fail('PDF pakeisti negalima.');
        } catch (InvoiceIsImmutable) {
            // laukiama
        }

        $stored = Invoice::query()->findOrFail($invoice->id);
        $this->assertSame('invoices/a.pdf', $stored->pdf_path);
        $this->assertSame(self::SHA, $stored->pdf_sha256);
    }

    public function test_the_pdf_cannot_be_cleared(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $invoice->attachPdf('invoices/a.pdf', self::SHA);

        $again = Invoice::query()->findOrFail($invoice->id);
        $again->pdf_path = null;

        $this->expectException(InvoiceIsImmutable::class);
        $again->save();
    }

    public function test_the_pdf_and_another_column_cannot_change_together(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $invoice->pdf_path = 'invoices/a.pdf';
        $invoice->pdf_sha256 = self::SHA;
        $invoice->amount_gross = 1;

        $this->expectException(InvoiceIsImmutable::class);
        $invoice->save();
    }

    public function test_the_hash_must_look_like_a_sha256(): void
    {
        $invoice = InvoiceFixtures::invoice();

        $this->expectException(InvalidArgumentException::class);
        $invoice->attachPdf('invoices/a.pdf', 'not-a-hash');
    }

    public function test_the_path_must_not_be_empty(): void
    {
        $invoice = InvoiceFixtures::invoice();

        $this->expectException(InvalidArgumentException::class);
        $invoice->attachPdf('', self::SHA);
    }

    public function test_an_invoice_cannot_be_deleted(): void
    {
        $invoice = InvoiceFixtures::invoice();

        try {
            $invoice->delete();
            $this->fail('Sąskaitos trinti negalima.');
        } catch (InvoiceIsImmutable) {
            // laukiama
        }

        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_the_money_is_stored_in_cents_as_integers(): void
    {
        $invoice = InvoiceFixtures::invoice(null, ['amount_net' => 19900, 'amount_gross' => 19900]);

        $stored = Invoice::query()->findOrFail($invoice->id);
        $this->assertSame(19900, $stored->amount_net);
        $this->assertSame(0, $stored->vat_amount);
        $this->assertSame('EUR', $stored->currency);
    }

    public function test_a_quiet_save_cannot_edit_an_invoice_either(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $invoice->amount_gross = 1;

        try {
            $invoice->saveQuietly();
            $this->fail('saveQuietly negali apeiti apsaugos.');
        } catch (InvoiceIsImmutable) {
            // laukiama
        }

        $this->assertSame(1990, Invoice::query()->findOrFail($invoice->id)->amount_gross);
    }

    public function test_a_quiet_delete_cannot_remove_an_invoice(): void
    {
        $invoice = InvoiceFixtures::invoice();

        try {
            $invoice->deleteQuietly();
            $this->fail('deleteQuietly negali apeiti apsaugos.');
        } catch (InvoiceIsImmutable) {
            // laukiama
        }

        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_only_one_of_the_pdf_columns_cannot_be_filled(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $invoice->pdf_path = 'invoices/a.pdf';

        try {
            $invoice->save();
            $this->fail('PDF kelias be hašo neįrašomas.');
        } catch (InvoiceIsImmutable) {
            // laukiama
        }

        $this->assertNull(Invoice::query()->findOrFail($invoice->id)->pdf_path);
    }

    public function test_attaching_the_same_pdf_twice_is_refused(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $invoice->attachPdf('invoices/a.pdf', self::SHA);

        $this->expectException(InvoiceIsImmutable::class);
        $invoice->attachPdf('invoices/a.pdf', self::SHA);
    }

    public function test_two_processes_cannot_both_attach_a_pdf(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $first = Invoice::query()->findOrFail($invoice->id);
        $second = Invoice::query()->findOrFail($invoice->id);

        $first->attachPdf('invoices/first.pdf', self::SHA);

        try {
            $second->attachPdf('invoices/second.pdf', str_repeat('c', 64));
            $this->fail('Antras procesas negali perrašyti PDF.');
        } catch (InvoiceIsImmutable) {
            // laukiama
        }

        $stored = Invoice::query()->findOrFail($invoice->id);
        $this->assertSame('invoices/first.pdf', $stored->pdf_path);
        $this->assertSame(self::SHA, $stored->pdf_sha256);
    }

    public function test_the_period_and_the_links_cannot_be_edited(): void
    {
        $account = new Account(['plan' => Plan::Plus]);
        $account->save();
        $invoice = InvoiceFixtures::invoice($account);

        foreach (['service_from' => '2027-01-01', 'service_to' => '2027-12-31', 'credits_invoice_id' => $invoice->id, 'account_id' => null, 'buyer_email' => 'kitas@example.test', 'stripe_invoice_id' => 'in_other'] as $column => $value) {
            $fresh = Invoice::query()->findOrFail($invoice->id);
            $fresh->{$column} = $value;

            try {
                $fresh->save();
                $this->fail("$column pakeisti negalima.");
            } catch (InvoiceIsImmutable) {
                // laukiama
            }
        }

        $this->assertSame('jonas@example.test', Invoice::query()->findOrFail($invoice->id)->buyer_email);
    }
}
