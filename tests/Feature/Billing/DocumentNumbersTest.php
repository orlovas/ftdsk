<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Services\DocumentNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\InvoiceFixtures;
use Tests\TestCase;

/**
 * Numeracija be spragų ir be pasikartojimų (docs/billing.md, `document_sequences`): numeris imamas toje pačioje
 * transakcijoje kaip ir dokumento įrašas.
 */
class DocumentNumbersTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_start_at_one_and_grow_by_one(): void
    {
        $numbers = app(DocumentNumbers::class);

        $this->assertSame(1, $numbers->next('FTD'));
        $this->assertSame(2, $numbers->next('FTD'));
        $this->assertSame(3, $numbers->next('FTD'));
    }

    public function test_series_count_separately(): void
    {
        $numbers = app(DocumentNumbers::class);

        $this->assertSame(1, $numbers->next('FTD'));
        $this->assertSame(1, $numbers->next('FTDK'));
        $this->assertSame(2, $numbers->next('FTD'));
        $this->assertSame(2, $numbers->next('FTDK'));
    }

    public function test_a_rolled_back_transaction_leaves_no_gap(): void
    {
        $numbers = app(DocumentNumbers::class);
        $this->assertSame(1, $numbers->next('FTD'));

        try {
            DB::transaction(function () use ($numbers): void {
                $this->assertSame(2, $numbers->next('FTD'));

                throw new RuntimeException('išdavimas nepavyko');
            });
        } catch (RuntimeException) {
            // laukiama
        }

        $this->assertSame(2, $numbers->next('FTD'), 'Atšauktos transakcijos numeris grįžta.');
    }

    public function test_a_rolled_back_invoice_does_not_burn_its_number(): void
    {
        $numbers = app(DocumentNumbers::class);

        try {
            DB::transaction(function () use ($numbers): void {
                $number = $numbers->next('FTD');
                InvoiceFixtures::invoice(null, ['number' => $number, 'full_number' => $numbers->format('FTD', $number)]);

                throw new RuntimeException('PDF nepavyko');
            });
        } catch (RuntimeException) {
            // laukiama
        }

        $this->assertSame(0, Invoice::query()->count());

        $number = DB::transaction(function () use ($numbers): int {
            $number = $numbers->next('FTD');
            InvoiceFixtures::invoice(null, ['number' => $number, 'full_number' => $numbers->format('FTD', $number)]);

            return $number;
        });

        $this->assertSame(1, $number);
        $this->assertSame(1, Invoice::query()->sole()->number);
    }

    public function test_many_numbers_are_unique_and_consecutive(): void
    {
        $numbers = app(DocumentNumbers::class);

        $taken = [];
        for ($i = 0; $i < 50; $i++) {
            $taken[] = DB::transaction(fn (): int => $numbers->next('FTD'));
        }

        $this->assertSame(range(1, 50), $taken);
    }

    public function test_it_continues_from_the_stored_counter(): void
    {
        DB::table('document_sequences')->insert(['series' => 'FTD', 'next_number' => 57]);

        $numbers = app(DocumentNumbers::class);

        $this->assertSame(57, $numbers->next('FTD'));
        $this->assertSame(58, $numbers->next('FTD'));
        $this->assertSame(59, DB::table('document_sequences')->where('series', 'FTD')->value('next_number'));
    }

    public function test_the_printed_number_comes_from_config(): void
    {
        config(['ftdsk.billing.number_digits' => 6]);

        $this->assertSame('FTD-000042', app(DocumentNumbers::class)->format('FTD', 42));
        $this->assertSame('FTDK-000001', app(DocumentNumbers::class)->format('FTDK', 1));

        config(['ftdsk.billing.number_digits' => 4]);

        $this->assertSame('FTD-0042', app(DocumentNumbers::class)->format('FTD', 42));
    }

    public function test_the_series_of_each_kind_come_from_config(): void
    {
        $this->assertSame('FTD', config('ftdsk.billing.invoice.series'));
        $this->assertSame('FTDK', config('ftdsk.billing.credit_note.series'));
        $this->assertNotSame(config('ftdsk.billing.invoice.series'), config('ftdsk.billing.credit_note.series'));
    }

    public function test_an_empty_series_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(DocumentNumbers::class)->next('');
    }

    public function test_an_unknown_series_is_refused_and_no_counter_row_is_created(): void
    {
        try {
            app(DocumentNumbers::class)->next('XYZ');
            $this->fail('An unknown series must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, DB::table('document_sequences')->where('series', 'XYZ')->count());
        }
    }
}
