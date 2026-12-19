<?php

namespace Tests\Support;

use App\Models\Account;
use App\Models\Invoice;

/**
 * Išduotas sąskaitos faktūros įrašas testams: kaip jį rašys išdavimo kodas (forceFill, ne masinis priskyrimas).
 */
final class InvoiceFixtures
{
    private static int $counter = 0;

    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function invoice(?Account $account = null, array $overrides = []): Invoice
    {
        $number = ++self::$counter;

        $invoice = new Invoice;
        $invoice->forceFill(array_merge([
            'kind' => 'invoice',
            'series' => 'FTD',
            'number' => $number,
            'full_number' => sprintf('FTD-%06d', $number),
            'account_id' => $account?->id,
            'issued_at' => '2027-03-02 10:00:00',
            'service_from' => '2027-03-02',
            'service_to' => '2027-04-01',
            'interval' => 'month',
            'buyer_type' => 'person',
            'buyer_name' => 'Jonas Jonaitis',
            'buyer_company_code' => null,
            'buyer_vat_code' => null,
            'buyer_address' => null,
            'buyer_country' => 'LT',
            'buyer_email' => 'jonas@example.test',
            'currency' => 'EUR',
            'amount_net' => 1990,
            'vat_rate_bp' => 0,
            'vat_amount' => 0,
            'amount_gross' => 1990,
            'stripe_invoice_id' => 'in_test_'.$number,
            'stripe_charge_id' => 'ch_test_'.$number,
            'created_at' => '2027-03-02 10:00:00',
        ], $overrides));
        $invoice->save();

        return $invoice;
    }
}
