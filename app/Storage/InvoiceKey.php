<?php

namespace App\Storage;

use App\Models\Invoice;

/**
 * Sąskaitos ar kreditinio dokumento PDF raktas: visada „i/“, todėl writeInvoice() nei originalo („o/“), nei kitų sričių
 * perrašyti negali (1 invariantas). Be paskyros: dokumentas lieka ir ją ištrynus (D-480).
 */
final readonly class InvoiceKey
{
    public string $value;

    public function __construct(Invoice $invoice)
    {
        $this->value = 'i/'.$invoice->id.'.pdf';
    }
}
