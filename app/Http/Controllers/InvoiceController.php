<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Http\Middleware\EnsureBillingEnabled;
use App\Models\Invoice;
use App\Storage\OriginalStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

/**
 * Sąskaitos PDF kabinete (ToS 5.7): tik savo paskyros. Baitai per programą neina (4 invariantas) – nukreipiama į pasirašytą
 * saugyklos adresą.
 */
final class InvoiceController extends Controller implements HasMiddleware
{
    /**
     * @return list<string>
     */
    public static function middleware(): array
    {
        return [EnsureBillingEnabled::class];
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
