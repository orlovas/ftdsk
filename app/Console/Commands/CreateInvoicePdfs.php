<?php

namespace App\Console\Commands;

use App\Alerts\AlertSender;
use App\Models\Invoice;
use App\Services\Billing\InvoicePdf;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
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
        $created = $failed = 0;

        foreach (Invoice::query()->whereNull('pdf_path')->orderBy('issued_at')->orderBy('id')->get() as $invoice) {
            try {
                $pdfs->create($invoice);
                $created++;
            } catch (Throwable $exception) {
                // Vieno dokumento klaida neturi sustabdyti kitų; ji įrašoma, o komanda baigiasi klaida.
                Log::error('Creating an invoice PDF failed.', ['invoice' => $invoice->id, 'error' => $exception->getMessage()]);
                $failed++;
                $this->warnAboutStuck($invoice, $alerts);
            }
        }

        $this->line('created: '.$created.', failed: '.$failed);

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** Klientui pažadėta sąskaita (ToS 5.7). Kartą per parą vienam dokumentui; žinutėje – tik numeris, be pirkėjo. */
    private function warnAboutStuck(Invoice $invoice, AlertSender $alerts): void
    {
        $key = 'invoice-pdf-stuck:'.$invoice->id;

        if ($invoice->created_at->isAfter(Carbon::now()->subMinutes((int) config('ftdsk.billing.pdf_alert_after_minutes'))) || ! Cache::add($key, true, 86400)) {
            return;
        }

        if (! $alerts->send('ftdsk: invoice '.$invoice->full_number.' still has no PDF. See the log.', 'Invoice PDF alert not delivered.', ['invoice' => $invoice->id])) {
            // Neišsiųsta žinutė neturi užčiaupti kitos visai parai.
            Cache::forget($key);
        }
    }
}
