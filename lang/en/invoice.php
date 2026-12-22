<?php

// PDF visada lietuviškas (InvoicePdf::LOCALE); vertimas – kad kalbų failai sutaptų.
return [
    'title' => [
        'invoice' => 'Invoice',
        'credit_note' => 'Credit note',
    ],
    'draft' => 'DRAFT',
    'number' => 'Series and number: :number',
    'issued' => 'Date of issue: :date',
    'credits' => 'Corrected invoice: :number, issued on :date',
    'seller' => 'Seller',
    'buyer' => 'Buyer',
    'company_code' => 'Company code :code',
    'buyer_code' => 'Company or self-employment code :code',
    'vat_code' => 'VAT number :code',
    'service' => 'Service',
    'quantity' => 'Quantity',
    'price' => 'Price',
    'amount' => 'Amount',
    'item' => [
        'month' => 'ftdsk+ subscription, 1 month',
        'year' => 'ftdsk+ subscription, 1 year',
    ],
    'period' => 'Period: :from – :to',
    'total' => 'Total',
    'no_vat' => 'VAT is not charged: :company is not registered for VAT.',
    'payment' => [
        'invoice' => 'Paid by card.',
        'credit_note' => 'The amount is refunded to the card.',
    ],
];
