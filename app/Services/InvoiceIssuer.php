<?php

namespace App\Services;

use App\Enums\BillingInterval;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Services\Billing\StripeInvoice;
use Illuminate\Support\Carbon;

/**
 * Vienintelė vieta, kuri išduoda mūsų sąskaitą faktūrą (D-459, D-487): numeris, sumos, pirkėjo rekvizitų kopija. Tik
 * eilutė `invoices`; PDF – atskirai (invoice-pdf). Viena Stripe sąskaita – vienas mūsų dokumentas: jei jau išduotas, nieko
 * nedaroma ir numeris neeikvojamas. Kviesti reikia transakcijoje: numeris imamas toje pačioje, todėl atšaukus ir numeris grįžta.
 *
 * Sumos centais: suma sumokėta = suma su mokesčiu; PVM 0 % (D-256), todėl be mokesčio ta pati. Pirkėjas – paskyros profilis
 * išdavimo akimirką; jo nėra – paskyros el. paštas kaip vardas (sumokėta paskyra neturi likti be dokumento). Šalis tada LT.
 * Paslaugos laikotarpis: nuo kitos sekundės po ankstesnio laikotarpio pabaigos iki naujo pabaigos dienos (UTC data).
 */
final class InvoiceIssuer
{
    public function __construct(private readonly DocumentNumbers $numbers) {}

    /**
     * @return Invoice|null null – šiai Stripe sąskaitai dokumentas jau išduotas
     */
    public function issue(Account $account, StripeInvoice $paid, BillingInterval $interval): ?Invoice
    {
        if (Invoice::query()->where('stripe_invoice_id', $paid->id)->exists()) {
            return null;
        }

        $profile = BillingProfile::query()->find($account->id);
        $series = (string) config('ftdsk.billing.invoice.series');
        $number = $this->numbers->next($series);
        $from = Carbon::createFromTimestampUTC($paid->periodStart ?? Carbon::now()->getTimestamp())->addSecond();
        $to = Carbon::createFromTimestampUTC($paid->periodEnd ?? $from->getTimestamp());

        $invoice = new Invoice;
        $invoice->forceFill([
            'kind' => 'invoice',
            'series' => $series,
            'number' => $number,
            'full_number' => $this->numbers->format($series, $number),
            'account_id' => $account->id,
            'issued_at' => Carbon::now(),
            'service_from' => $from->toDateString(),
            'service_to' => $to->toDateString(),
            'interval' => $interval->value,
            'buyer_type' => $profile?->buyer_type->value ?? 'person',
            'buyer_name' => $profile?->name ?? $account->email ?? $paid->customerName ?? $paid->email ?? '-',
            'buyer_company_code' => $profile?->company_code,
            'buyer_vat_code' => $profile?->vat_code,
            'buyer_address' => $profile?->address,
            'buyer_country' => $profile?->country ?? 'LT',
            'buyer_email' => $account->email ?? $paid->email ?? '',
            'currency' => $paid->currency,
            'amount_net' => $paid->amountPaid,
            'vat_rate_bp' => 0,
            'vat_amount' => 0,
            'amount_gross' => $paid->amountPaid,
            'stripe_invoice_id' => $paid->id,
            'stripe_charge_id' => $paid->chargeId,
        ])->save();

        return $invoice;
    }
}
