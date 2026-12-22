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

    public int $tries = 6;

    /** Toje pačioje eilėje – prisijungimo laiškai: pakibusi saugykla jų ilgiau nestabdo. */
    public int $timeout = 30;

    public function __construct(public readonly string $invoiceId)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    /**
     * Kartu apie 5 val.: trumpas saugyklos ar pašto sutrikimas neturi reikalauti žmogaus.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 14400];
    }

    /** Visi bandymai nepavyko: dokumentas kabinete yra, bet laiškas pažadėtas (ToS 5.7). */
    public function failed(): void
    {
        $number = Invoice::query()->whereKey($this->invoiceId)->value('full_number') ?? $this->invoiceId;

        app(AlertSender::class)->send(
            'ftdsk: invoice '.$number.' was not emailed. See failed_jobs; after fixing the cause run php artisan queue:retry.',
            'Undelivered invoice alert not delivered.',
            ['invoice' => $this->invoiceId],
        );
    }

    public function handle(OriginalStore $store): void
    {
        $invoice = Invoice::query()->with('account')->findOrFail($this->invoiceId);
        // Paskyros gali nebebūti (D-480): tada – adresas iš paties dokumento.
        $to = $invoice->account->email ?? $invoice->buyer_email;

        if ($to === '') {
            throw new RuntimeException('No address for the invoice: '.$invoice->id);
        }

        $pdf = stream_get_contents($store->read((string) $invoice->pdf_path));

        if ($pdf === false || hash('sha256', $pdf) !== $invoice->pdf_sha256) {
            throw new RuntimeException('The stored PDF differs from the issued one: '.$invoice->id);
        }

        // Laiškas – paskyros kalba; pats dokumentas visada lietuviškas.
        Mail::to($to)->locale($invoice->account?->preferredLocale())->send(new InvoiceIssued($invoice->kind, $invoice->full_number, $pdf, cabinet: $invoice->account !== null));
    }
}
