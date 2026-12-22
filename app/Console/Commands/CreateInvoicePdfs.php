<?php

namespace App\Console\Commands;

use App\Alerts\AlertSender;
use App\Models\Invoice;
use App\Services\Billing\InvoicePdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Išduotų dokumentų, kurie dar be PDF, failai (žr. InvoicePdf). Pagal tvarkaraštį (routes/console.php): atskiros eilės užduoties
 * nėra, todėl nepavykę ir iki šios komandos išduoti dokumentai sutvarkomi tuo pačiu keliu.
 */
class CreateInvoicePdfs extends Command
{
    protected $signature = 'ftdsk:invoice-pdfs';

    protected $description = 'Sukuria išduotų sąskaitų PDF';

    public function handle(InvoicePdf $pdfs, AlertSender $alerts): int
    {
        $created = 0;
        $failed = [];

        foreach (Invoice::query()->whereNull('pdf_path')->orderBy('issued_at')->orderBy('id')->get() as $invoice) {
            try {
                $pdfs->create($invoice);
                $created++;
            } catch (Throwable $exception) {
                // Vieno dokumento klaida neturi sustabdyti kitų; ji įrašoma, o komanda baigiasi klaida.
                Log::error('Creating an invoice PDF failed.', ['invoice' => $invoice->id, 'exception' => $exception]);
                $failed[] = $invoice->full_number;
            }
        }

        // Klientui pažadėta sąskaita (ToS 5.7). Kartą per parą; žinutėje – tik numeriai, be pirkėjo.
        if ($failed !== [] && Cache::add('invoice-pdf-failed', true, 86400)) {
            $alerts->send('ftdsk: no PDF for '.count($failed).' invoice(s), first '.$failed[0].'. See the log.', 'Invoice PDF alert not delivered.');
        }

        $this->line('created: '.$created.', failed: '.count($failed));

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
