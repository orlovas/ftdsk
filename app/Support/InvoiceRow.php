<?php

namespace App\Support;

use App\Models\Invoice;

/**
 * Viena dokumento eilutė kabinete: sąrašui „Sąskaitos“ ir paskutinei sąskaitai tarifo puslapyje.
 */
final class InvoiceRow
{
    /**
     * @return array{number: string, about: string, url: string|null} url null – PDF dar ruošiamas (ftdsk:invoice-pdfs)
     */
    public static function of(Invoice $invoice, string $locale): array
    {
        return [
            'number' => $invoice->full_number,
            'about' => __('invoice.list.about', [
                'title' => __('invoice.title.'.$invoice->kind->value),
                'date' => $invoice->issuedOn(),
                'amount' => Euro::exact($invoice->signedCents(), $locale),
            ]),
            'url' => $invoice->pdf_path === null ? null : route('app.billing.invoice', ['invoice' => $invoice->id]),
        ];
    }
}
