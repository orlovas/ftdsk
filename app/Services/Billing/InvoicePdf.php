<?php

namespace App\Services\Billing;

use App\Enums\InvoiceKind;
use App\Models\Invoice;
use App\Storage\InvoiceKey;
use App\Storage\OriginalStore;
use App\Support\Euro;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Locale;
use RuntimeException;

/**
 * Išduotos sąskaitos ar kreditinio dokumento PDF (D-276, D-459, D-500): lietuviškai, vieną kartą, į privačią saugyklą. Viskas,
 * ką jis rodo, imama iš eilutės `invoices` ir pardavėjo rekvizitų konfigūracijoje; profilis nebeskaitomas.
 *
 * Kreditinio dokumento suma duomenų bazėje teigiama (D-478), minusas atsiranda tik čia (D-505).
 */
final class InvoicePdf
{
    public function __construct(private readonly OriginalStore $store) {}

    /**
     * Pakartota saugu: jau prisegtas PDF nekeičiamas. Eilutė laikoma užrakinta iki įrašymo, kad kitas procesas neperrašytų
     * failo, kurio hašas jau užrašytas.
     *
     * @throws RuntimeException kai trūksta rekvizitų arba dokumento išduoti dar negalima
     */
    public function create(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->pdf_path !== null) {
                return;
            }

            $file = tmpfile();
            $path = $file === false ? null : stream_get_meta_data($file)['uri'] ?? null;

            if ($file === false || $path === null) {
                throw new RuntimeException('No temporary file for the invoice PDF.');
            }

            $pdf = $this->render($locked);

            if (fwrite($file, $pdf) !== strlen($pdf)) {
                throw new RuntimeException('Writing the invoice PDF failed.');
            }

            $key = new InvoiceKey($locked);
            $this->store->writeInvoice($key, $path);
            $locked->attachPdf($key->value, hash('sha256', $pdf));
        });
    }

    private function render(Invoice $invoice): string
    {
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);

        // Šriftai – dompdf paketo DejaVu Sans (turi lietuviškas raides). Jų matmenų talpykla – storage/: vendor/ serveryje
        // neįrašomas. Šablonas nieko nekrauna, todėl nei protokolų, nei PHP, nei JavaScript jam nereikia.
        $dompdf = new Dompdf((new Options)
            ->setDefaultFont('DejaVu Sans')
            ->setFontCache($cache)
            ->setChroot($cache)
            ->setAllowedProtocols([])
            ->setIsRemoteEnabled(false)
            ->setIsPhpEnabled(false)
            ->setIsJavascriptEnabled(false));
        $dompdf->setPaper('A4');
        $dompdf->loadHtml($this->view($invoice)->render(), 'UTF-8');
        $dompdf->render();

        return $dompdf->output();
    }

    public function view(Invoice $invoice): View
    {
        if ($invoice->vat_amount !== 0) {
            // PVM eilučių šablonas neturi (D-256): geriau jokio dokumento nei neteisingas.
            throw new RuntimeException('The invoice PDF does not support VAT yet.');
        }

        $credit = $invoice->kind === InvoiceKind::CreditNote;
        // Dokumentas – tik lietuviškai, kad ir kokia paskyros kalba.
        $locale = (string) config('ftdsk.billing.invoice.locale');
        $original = $credit ? Invoice::query()->findOrFail($invoice->credits_invoice_id) : null;

        return view('pdf.invoice', [
            'locale' => $locale,
            'invoice' => $invoice,
            'original' => $original,
            'draft' => $this->draft(),
            'seller' => $this->seller(),
            'country' => Locale::getDisplayRegion('-'.$invoice->buyer_country, $locale),
            'issued' => $this->date($invoice),
            'originalIssued' => $original === null ? null : $this->date($original),
            'amount' => Euro::exact($credit ? -$invoice->amount_gross : $invoice->amount_gross, $locale),
        ]);
    }

    private function draft(): bool
    {
        $draft = (bool) config('ftdsk.billing.invoice.draft');

        // Tikram pirkėjui juodraštis neišduodamas: jo pakeisti nebebūtų galima.
        if ($draft && (bool) config('ftdsk.billing.allow_live_events')) {
            throw new RuntimeException('Live payments are on, but BILLING_INVOICE_DRAFT is still true.');
        }

        return $draft;
    }

    /**
     * @return array{name: string, code: string, address: string, email: string}
     */
    private function seller(): array
    {
        $seller = [];

        foreach (['name' => 'company_name', 'code' => 'company_code', 'address' => 'company_address', 'email' => 'contact_email'] as $field => $setting) {
            $value = config('ftdsk.landing.'.$setting);
            $seller[$field] = is_string($value) && $value !== '' ? $value
                : throw new RuntimeException('The invoice PDF needs ftdsk.landing.'.$setting.'.');
        }

        return $seller;
    }

    /** Išrašymo diena – žmogaus, ne UTC. */
    private function date(Invoice $invoice): string
    {
        return $invoice->issued_at->copy()->setTimezone((string) config('ftdsk.display_timezone'))->format('Y-m-d');
    }
}
