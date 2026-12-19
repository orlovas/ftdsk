<?php

namespace App\Enums;

enum InvoiceKind: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
}
