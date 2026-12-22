<?php

namespace App\Jobs;

use App\Alerts\AlertSender;
use App\Mail\InvoiceIssued;
use App\Models\Invoice;
use App\Storage\OriginalStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Sąskaita ar kreditinis dokumentas el. paštu (ToS 5.7), PDF – priede. Eilėje – tik id. Priedas – tas pats failas, kurio hašas
 * užrašytas (D-499): pakitęs klientui nesiunčiamas.
 */
final class SendInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $invoiceId)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    /** Visi bandymai nepavyko: dokumentas kabinete yra, bet laiškas pažadėtas (ToS 5.7). */
    public function failed(): void
    {
        app(AlertSender::class)->send(
            'ftdsk: invoice '.$this->invoiceId.' was not emailed. See failed_jobs; after fixing the cause run php artisan queue:retry.',
            'Undelivered invoice alert not delivered.',
            ['invoice' => $this->invoiceId],
        );
    }

    public function handle(OriginalStore $store): void
    {
        $invoice = Invoice::query()->with('account')->findOrFail($this->invoiceId);
        // Paskyros gali nebebūti (D-480): tada – adresas iš paties dokumento.
        $to = $invoice->account?->email === null ? $invoice->buyer_email : $invoice->account;

        if ($to === '') {
            return;
        }

        $pdf = stream_get_contents($store->read((string) $invoice->pdf_path));

        if ($pdf === false || hash('sha256', $pdf) !== $invoice->pdf_sha256) {
            throw new RuntimeException('The stored PDF differs from the issued one: '.$invoice->id);
        }

        // Paskyrai laiškas eina jos kalba (Account::preferredLocale); pats dokumentas visada lietuviškas.
        Mail::to($to)->send(new InvoiceIssued($invoice->kind, $invoice->full_number, $pdf));
    }
}
