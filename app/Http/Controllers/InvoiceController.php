<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Models\Invoice;
use App\Storage\OriginalStore;
use App\Support\Euro;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sąskaitos kabinete (ToS 5.7): tik savo paskyros. Pirkimo vėliava (EnsureBillingEnabled) čia netaikoma tyčia: išjungus pirkimą,
 * jau išduotus dokumentus klientas turi gauti toliau. Baitai per programą neina (4 invariantas) – nukreipiama į pasirašytą adresą.
 */
final class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $locale = app()->getLocale();

        return view('app.invoices', ['invoices' => Invoice::query()->where('account_id', CurrentDevice::of($request)->account->id)
            ->orderByDesc('issued_at')->orderByDesc('id')->get()
            ->map(fn (Invoice $invoice): array => [
                'number' => $invoice->full_number,
                'about' => __('invoice.list.about', [
                    'title' => __('invoice.title.'.$invoice->kind->value),
                    'date' => $invoice->issuedOn(),
                    'amount' => Euro::exact($invoice->signedCents(), $locale),
                ]),
                'url' => $invoice->pdf_path === null ? null : route('app.billing.invoice', ['invoice' => $invoice->id]),
            ])->all()]);
    }

    public function show(Request $request, string $invoice, OriginalStore $originals): RedirectResponse
    {
        // Svetima ir neegzistuojanti sąskaita atsako vienodai: 404.
        $found = Invoice::query()->where('account_id', CurrentDevice::of($request)->account->id)
            ->whereNotNull('pdf_path')->findOrFail($invoice);

        $response = redirect()->away($originals->downloadUrl(
            (string) $found->pdf_path,
            $found->full_number.'.pdf',
            'application/pdf',
            now()->addMinutes((int) config('ftdsk.download.url_ttl_minutes')),
        ));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
