<?php

namespace Tests\Feature\Billing;

use App\Alerts\AlertChannel;
use App\Models\Invoice;
use App\Services\Billing\InvoicePdf;
use App\Storage\OriginalStore;
use FontLib\Font;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakeOriginalStore;
use Tests\Support\InvoiceFixtures;
use Tests\Support\PdfText;
use Tests\TestCase;

/**
 * Sąskaitos ir kreditinio dokumento PDF (D-276, D-459, D-500, D-505). Pardavėjo rekvizitai čia išgalvoti.
 */
class InvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    private FakeOriginalStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = new FakeOriginalStore;
        $this->app->instance(OriginalStore::class, $this->store);
        config(['ftdsk.landing.company_name' => 'MB Pavyzdys', 'ftdsk.landing.company_code' => '000000000', 'ftdsk.landing.company_address' => 'Pavyzdžio g. 1, Vilnius', 'ftdsk.landing.contact_email' => 'hello@example.test']);
    }

    public function test_an_invoice_gets_one_pdf_that_never_changes(): void
    {
        $invoice = InvoiceFixtures::invoice(overrides: ['full_number' => 'FTD-000007', 'issued_at' => '2027-03-02 22:30:00']);

        $this->create('created: 1, failed: 0');

        $invoice->refresh();
        $this->assertSame('i/'.$invoice->id.'.pdf', $invoice->pdf_path);
        $pdf = $this->store->contents[$invoice->pdf_path];
        $this->assertSame(hash('sha256', $pdf), $invoice->pdf_sha256);
        $this->assertStringStartsWith('%PDF-', $pdf);

        // Data – Vilniaus: 22:30 UTC ten jau kita diena.
        foreach (['Sąskaita faktūra', 'JUODRAŠTIS', 'FTD-000007', 'Išrašymo data: 2027-03-03', 'MB Pavyzdys', 'Įmonės kodas 000000000', 'Pavyzdžio g. 1, Vilnius',
            'Jonas Jonaitis', 'Lietuva', 'jonas@example.test', 'ftdsk+ prenumerata, 1 mėnuo', 'Laikotarpis: 2027-03-02 – 2027-04-01', "19,90\u{a0}€", 'PVM neskaičiuojamas'] as $text) {
            $this->assertStringContainsString($text, PdfText::of($pdf));
        }
        $this->assertStringNotContainsString('−', PdfText::of($pdf));

        // Profilis ar konfigūracija po to gali keistis: dokumentas – ne.
        config(['ftdsk.landing.company_name' => 'MB Kita']);
        $this->create('created: 0, failed: 0');
        app(InvoicePdf::class)->create($invoice);
        $this->assertSame($pdf, $this->store->contents[$invoice->pdf_path]);
    }

    public function test_a_credit_note_is_positive_in_the_database_negative_on_paper_and_names_its_invoice(): void
    {
        $invoice = InvoiceFixtures::invoice(overrides: ['full_number' => 'FTD-000001', 'interval' => 'year', 'amount_net' => 19900, 'amount_gross' => 19900]);
        $credit = InvoiceFixtures::invoice(overrides: ['kind' => 'credit_note', 'series' => 'FTDK', 'full_number' => 'FTDK-000001', 'credits_invoice_id' => $invoice->id,
            'stripe_invoice_id' => null, 'stripe_refund_id' => 're_1', 'amount_net' => 1659, 'amount_gross' => 1659, 'issued_at' => '2027-03-05 10:00:00']);

        $this->create('created: 2, failed: 0');

        $this->assertSame(1659, $credit->refresh()->amount_gross);
        $text = $this->textOf($credit);
        foreach (['Kreditinis dokumentas', 'FTDK-000001', 'Taisoma sąskaita: FTD-000001, išrašyta 2027-03-02', "−16,59\u{a0}€", 'Suma grąžinama į mokėjimo kortelę'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertSame(3, substr_count($text, "−16,59\u{a0}€"));
        $this->assertSame(3, substr_count($text, '16,59'));

        $original = $this->textOf($invoice->refresh());
        $this->assertStringContainsString("199,00\u{a0}€", $original);
        $this->assertStringContainsString('1 metai', $original);
        $this->assertStringNotContainsString('−', $original);
        $this->assertStringNotContainsString('Taisoma', $original);
    }

    public function test_lithuanian_letters_are_printed_with_a_font_that_has_them(): void
    {
        $letters = 'ąčęėįšųūž ĄČĘĖĮŠŲŪŽ „“ – − €';
        $invoice = InvoiceFixtures::invoice(overrides: ['buyer_name' => $letters]);

        $this->create('created: 1, failed: 0');

        $pdf = $this->store->contents[(string) $invoice->refresh()->pdf_path];
        $this->assertStringContainsString($letters, PdfText::of($pdf));
        preg_match_all('/\/BaseFont \/([\w+-]+)/', $pdf, $fonts);
        $this->assertNotSame([], $fonts[1]);
        foreach ($fonts[1] as $font) {
            $this->assertStringContainsString('DejaVuSans', $font);
        }

        // Tekstas PDF faile dar nereiškia, kad šriftas raidę turi: be jos skaitytojas matytų kvadratėlį.
        foreach (['DejaVuSans', 'DejaVuSans-Bold'] as $name) {
            $font = Font::load(base_path('vendor/dompdf/dompdf/lib/fonts/'.$name.'.ttf'));
            $this->assertNotNull($font);
            $glyphs = $font->getUnicodeCharMap();
            foreach (mb_str_split(str_replace(' ', '', $letters)) as $letter) {
                $this->assertArrayHasKey(mb_ord($letter), $glyphs, $name.': '.$letter);
            }
        }
    }

    public function test_buyer_details_are_printed_as_text_and_load_nothing(): void
    {
        $evil = '<img src="file:///etc/passwd"><script type="text/php">echo 1;</script><b>A&B</b>';
        $invoice = InvoiceFixtures::invoice(overrides: ['buyer_type' => 'company', 'buyer_name' => $evil, 'buyer_company_code' => '123', 'buyer_vat_code' => 'LT1', 'buyer_address' => '<style>*{display:none}</style>Gatvė 1']);

        $this->create('created: 1, failed: 0');

        $text = str_replace("\n", '', $this->textOf($invoice->refresh()));
        $this->assertStringContainsString('<b>A&B</b>', $text);
        $this->assertStringContainsString('<style>*{display:none}</style>Gatvė 1', $text);
        $this->assertStringContainsString('individualios veiklos kodas 123', $text);
        $this->assertStringContainsString('PVM mokėtojo kodas LT1', $text);
        $this->assertStringNotContainsString('/Subtype /Image', $this->store->contents[(string) $invoice->pdf_path]);
    }

    public function test_the_font_cache_is_in_storage_because_vendor_is_read_only_on_the_server(): void
    {
        $cache = storage_path('framework/cache/dompdf');
        File::deleteDirectory($cache);
        $before = $this->vendorFonts();
        InvoiceFixtures::invoice();

        $this->create('created: 1, failed: 0');

        $this->assertNotSame([], File::files($cache));
        $this->assertSame($before, $this->vendorFonts());
    }

    #[TestWith(['ftdsk.landing.company_code', null])]
    #[TestWith(['ftdsk.landing.company_address', null])]
    #[TestWith(['ftdsk.landing.company_name', ''])]
    #[TestWith(['ftdsk.billing.allow_live_events', true])]
    public function test_without_our_details_or_with_a_draft_for_real_money_nothing_is_issued_and_the_operator_knows(string $setting, mixed $value): void
    {
        $before = config($setting);
        config([$setting => $value]);
        $invoice = InvoiceFixtures::invoice(overrides: ['full_number' => 'FTD-000009', 'created_at' => now()]);

        $this->artisan('ftdsk:invoice-pdfs')->expectsOutput('created: 0, failed: 1')->assertFailed();

        $channel = app(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);
        // Trumpas sutrikimas susitvarko pats; po valandos – jau ne.
        $this->assertSame([], $channel->messages);
        $this->travel(61)->minutes();
        $channel->down = true;
        $this->artisan('ftdsk:invoice-pdfs')->assertFailed();
        $channel->down = false;
        $this->artisan('ftdsk:invoice-pdfs')->assertFailed();
        $this->artisan('ftdsk:invoice-pdfs')->assertFailed();

        $this->assertSame(['ftdsk: invoice FTD-000009 still has no PDF. See the log.'], $channel->messages);
        $this->assertNull($invoice->refresh()->pdf_path);
        $this->assertSame([], $this->store->objects);

        config([$setting => $before]);
        $this->create('created: 1, failed: 0');
    }

    public function test_after_the_draft_ends_the_label_is_gone(): void
    {
        config(['ftdsk.billing.invoice.draft' => false, 'ftdsk.billing.allow_live_events' => true]);
        $invoice = InvoiceFixtures::invoice();

        $this->create('created: 1, failed: 0');

        $this->assertStringNotContainsString('JUODRAŠTIS', $this->textOf($invoice->refresh()));
    }

    public function test_an_unreachable_store_leaves_the_invoice_for_the_next_run(): void
    {
        $invoice = InvoiceFixtures::invoice();
        $this->store->down = true;
        $this->artisan('ftdsk:invoice-pdfs')->expectsOutput('created: 0, failed: 1')->assertFailed();
        $this->assertNull($invoice->refresh()->pdf_path);

        $this->store->down = false;
        $this->create('created: 1, failed: 0');
    }

    public function test_an_invoice_with_vat_is_refused(): void
    {
        $this->expectException(RuntimeException::class);

        app(InvoicePdf::class)->create(InvoiceFixtures::invoice(overrides: ['vat_rate_bp' => 2100, 'vat_amount' => 345]));
    }

    public function test_the_command_is_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('ftdsk:invoice-pdfs')->assertSuccessful();
    }

    private function create(string $output): void
    {
        $this->artisan('ftdsk:invoice-pdfs')->expectsOutput($output)->assertSuccessful();
    }

    private function textOf(Invoice $invoice): string
    {
        return PdfText::of($this->store->contents[(string) $invoice->pdf_path]);
    }

    /**
     * @return array<string, string>
     */
    private function vendorFonts(): array
    {
        $files = [];
        foreach (File::files(base_path('vendor/dompdf/dompdf/lib/fonts')) as $file) {
            $files[$file->getFilename()] = (string) md5_file($file->getPathname());
        }

        return $files;
    }
}
