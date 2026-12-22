<?php

namespace Tests\Feature\Billing;

use App\Alerts\AlertChannel;
use App\Jobs\SendInvoice;
use App\Mail\InvoiceIssued;
use App\Models\Account;
use App\Models\Invoice;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakeOriginalStore;
use Tests\Support\InvoiceFixtures;
use Tests\TestCase;

/**
 * ToS 5.7: sąskaita ateina el. paštu ir atsisiunčiama kabinete, tik savininkui. Pats PDF – InvoicePdfTest.
 */
class InvoiceDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private FakeOriginalStore $store;

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = new FakeOriginalStore;
        $this->app->instance(OriginalStore::class, $this->store);
        config(['ftdsk.billing.enabled' => true, 'ftdsk.landing.company_code' => '000000000', 'ftdsk.landing.company_address' => 'Pavyzdžio g. 1, Vilnius']);
        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->account->forceFill(['email' => 'ona@example.test'])->save();
    }

    // ------------------------------------------------------------ laiškas

    #[TestWith(['lt', 'ftdsk+ sąskaita FTD-000001', 'ftdsk+ kreditinis dokumentas FTDK-000001'])]
    #[TestWith(['en', 'ftdsk+ invoice FTD-000001', 'ftdsk+ credit note FTDK-000001'])]
    public function test_every_document_is_emailed_once_with_the_same_pdf_attached(string $locale, string $invoiceSubject, string $creditSubject): void
    {
        $this->account->forceFill(['locale' => $locale])->save();
        [$invoice, $credit] = $this->documents();

        $this->createPdfs();
        $this->createPdfs();

        $letters = $this->letters();
        $this->assertCount(2, $letters);
        foreach ([[$invoice, $invoiceSubject], [$credit, $creditSubject]] as $i => [$document, $subject]) {
            $letters[$i]->assertHasSubject($subject);
            $this->assertSame($locale, $letters[$i]->locale);
            $this->assertTrue($letters[$i]->hasTo('ona@example.test'));
            $letters[$i]->assertHasAttachedData($this->store->contents[(string) $document->refresh()->pdf_path], $document->full_number.'.pdf', ['mime' => 'application/pdf']);
        }
    }

    public function test_after_the_account_is_gone_the_address_on_the_document_is_used(): void
    {
        InvoiceFixtures::invoice(null, ['buyer_email' => 'buvusi@example.test']);
        $this->createPdfs();

        $letter = $this->letters()[0];
        $this->assertTrue($letter->hasTo('buvusi@example.test'));
        $this->assertStringNotContainsString(route('app.billing.invoices'), $letter->render());
    }

    public function test_a_file_that_differs_from_the_issued_one_is_not_sent_and_the_operator_knows(): void
    {
        $invoice = InvoiceFixtures::invoice($this->account);
        $this->createPdfs();
        $this->store->contents[(string) $invoice->refresh()->pdf_path] = '%PDF-kitas';
        Mail::fake();
        $job = Queue::pushed(SendInvoice::class)->sole();

        $this->assertThrows(fn () => $job->handle($this->store), RuntimeException::class);
        $job->failed();

        Mail::assertNothingSent();
        $channel = app(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);
        $this->assertStringContainsString($invoice->full_number.' was not emailed', $channel->messages[0]);
        $this->assertStringNotContainsString('ona@example.test', $channel->messages[0]);
    }

    public function test_without_any_address_the_job_fails_loudly(): void
    {
        $this->account->forceFill(['email' => null])->save();
        InvoiceFixtures::invoice($this->account, ['buyer_email' => '']);
        $this->createPdfs();

        $this->expectExceptionMessage('No address for the invoice');
        $this->letters();
    }

    public function test_the_letter_keeps_the_account_language_when_the_address_comes_from_the_document(): void
    {
        $this->account->forceFill(['email' => null, 'locale' => 'en'])->save();
        InvoiceFixtures::invoice($this->account, ['buyer_email' => 'ona@example.test']);
        $this->createPdfs();

        $this->assertSame('en', $this->letters()[0]->locale);
    }

    public function test_when_the_storage_is_down_nothing_is_sent_and_the_job_retries_for_hours(): void
    {
        InvoiceFixtures::invoice($this->account);
        $this->createPdfs();
        $this->store->down = true;
        Mail::fake();
        $job = Queue::pushed(SendInvoice::class)->sole();

        $this->assertThrows(fn () => $job->handle($this->store), OriginalStoreUnavailable::class);
        Mail::assertNothingSent();
        $this->assertCount($job->tries - 1, $job->backoff());
        $this->assertGreaterThan(3 * 3600, array_sum($job->backoff()));
    }

    // ------------------------------------------------------------ kabinetas

    public function test_the_page_lists_own_documents_and_the_link_leads_to_a_signed_address(): void
    {
        $this->freezeTime();
        $this->page()->assertSee(__('invoice.list.empty'));
        foreach (['app.billing', 'app.profile'] as $route) {
            $this->asDevice($this->device)->get(route($route))->assertOk()->assertDontSee(route('app.billing.invoices'), false);
        }

        [$invoice, $credit] = $this->documents();
        $this->page()->assertSee(__('invoice.list.title'))->assertSee(__('invoice.list.preparing'));
        $this->createPdfs();

        $this->page()->assertSeeInOrder(['FTDK-000001', "−5,00\u{a0}€", 'FTD-000001', "19,90\u{a0}€"])
            ->assertDontSee(__('invoice.list.preparing'))
            ->assertSee(route('app.billing.invoice', ['invoice' => $credit->id]), false);

        foreach (['app.billing', 'app.profile'] as $route) {
            $this->asDevice($this->device)->get(route($route))->assertOk()->assertSee(route('app.billing.invoices'), false);
        }

        $response = $this->download($invoice)->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://originals.test/i/'.$invoice->id.'.pdf?', $location);
        $this->assertStringContainsString('name=FTD-000001.pdf', $location);
        $this->assertStringContainsString('expires='.now()->addMinutes(15)->getTimestamp(), $location);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_nobody_else_can_open_or_see_the_document(): void
    {
        $other = InvoiceFixtures::invoice($this->accountOf($this->signIn()), ['full_number' => 'FTD-000777']);
        $orphan = InvoiceFixtures::invoice(null, ['full_number' => 'FTD-000778']);
        $this->createPdfs();

        $this->page()->assertDontSee('FTD-000777')->assertDontSee('FTD-000778');
        $this->download($other)->assertNotFound();
        $this->download($orphan)->assertNotFound();
        $this->asNewBrowser()->get(route('app.billing.invoice', ['invoice' => $other->id]))->assertUnauthorized();
        $this->assertSame(0, $this->store->downloadUrlsIssued);
    }

    public function test_a_document_without_a_pdf_answers_not_found(): void
    {
        $this->download(InvoiceFixtures::invoice($this->account))->assertNotFound();
    }

    public function test_issued_documents_stay_available_when_buying_is_switched_off(): void
    {
        $invoice = InvoiceFixtures::invoice($this->account);
        $this->createPdfs();
        config(['ftdsk.billing.enabled' => false]);

        $this->page()->assertSee($invoice->full_number);
        $this->download($invoice)->assertRedirect();
        $this->assertStringContainsString(route('app.billing.invoices'), $this->letters()[0]->render());
    }

    // ------------------------------------------------------------ pagalbininkai

    /**
     * @return array{Invoice, Invoice}
     */
    private function documents(): array
    {
        $invoice = InvoiceFixtures::invoice($this->account, ['full_number' => 'FTD-000001']);
        $credit = InvoiceFixtures::invoice($this->account, ['kind' => 'credit_note', 'series' => 'FTDK', 'full_number' => 'FTDK-000001', 'credits_invoice_id' => $invoice->id,
            'stripe_invoice_id' => null, 'stripe_refund_id' => 're_1', 'amount_net' => 500, 'amount_gross' => 500, 'issued_at' => '2027-03-05 10:00:00']);

        return [$invoice, $credit];
    }

    private function createPdfs(): void
    {
        $this->artisan('ftdsk:invoice-pdfs')->assertSuccessful();
    }

    /**
     * Eilė testuose netikra: jos užduotys įvykdomos čia.
     *
     * @return list<InvoiceIssued>
     */
    private function letters(): array
    {
        Mail::fake();
        Queue::pushed(SendInvoice::class)->each(fn (SendInvoice $job) => $job->handle($this->store));

        return array_values(Mail::sent(InvoiceIssued::class)->all());
    }

    /**
     * @return TestResponse<Response>
     */
    private function page(): TestResponse
    {
        return $this->asDevice($this->device)->get(route('app.billing.invoices'))->assertOk();
    }

    /**
     * @return TestResponse<Response>
     */
    private function download(Invoice $invoice): TestResponse
    {
        return $this->asDevice($this->device)->get(route('app.billing.invoice', ['invoice' => $invoice->id]));
    }
}
