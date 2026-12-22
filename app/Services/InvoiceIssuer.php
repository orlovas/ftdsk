<?php

namespace App\Services;

use App\Enums\BillingInterval;
use App\Enums\InvoiceKind;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Services\Billing\StripeInvoice;
use App\Support\StripeRefund;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Vienintelė vieta, kuri išduoda mūsų sąskaitą faktūrą (D-459, D-487): numeris, sumos, pirkėjo rekvizitų kopija. Tik
 * eilutė `invoices`; PDF – atskirai (invoice-pdf). Viena Stripe sąskaita – vienas mūsų dokumentas: jei jau išduotas, nieko
 * nedaroma ir numeris neeikvojamas. Viduje vykdoma transakcijoje: numeris ir įrašas visada atšaukiami kartu (D-276).
 *
 * Sumos centais, valiuta tik EUR: suma sumokėta = suma su mokesčiu; PVM 0 % (D-256), todėl be mokesčio ta pati. Pirkėjas – paskyros profilis
 * išdavimo akimirką; jo nėra – paskyros el. paštas kaip vardas (sumokėta paskyra neturi likti be dokumento). Šalis tada LT.
 * Grąžinus pinigus – kreditinis dokumentas (credit): savo serija ir numeris, nuoroda į pradinę sąskaitą, jos pirkėjo ir
 * laikotarpio kopija. Suma – grąžinta, teigiamas skaičius (D-478); minusą rodo PDF. Viena Stripe grąžinimo operacija – vienas
 * dokumentas; visi kartu niekada neviršija pradinės sąskaitos.
 *
 * Paslaugos laikotarpis: nuo kitos sekundės po ankstesnio laikotarpio pabaigos iki naujo pabaigos dienos (UTC data).
 */
final class InvoiceIssuer
{
    public function __construct(private readonly DocumentNumbers $numbers) {}

    /**
     * @return Invoice|null null – šiai Stripe sąskaitai dokumentas jau išduotas
     *
     * @throws InvalidArgumentException jei valiuta ne EUR arba nėra paslaugos laikotarpio
     */
    public function issue(Account $account, StripeInvoice $paid, BillingInterval $interval): ?Invoice
    {
        if (strtoupper($paid->currency) !== 'EUR') {
            throw new InvalidArgumentException('Invoice currency must be EUR: '.$paid->id);
        }

        if ($paid->periodStart === null || $paid->periodEnd === null || $paid->periodEnd <= $paid->periodStart) {
            throw new InvalidArgumentException('Invoice service period is required and valid: '.$paid->id);
        }

        $periodStart = $paid->periodStart;
        $periodEnd = $paid->periodEnd;

        return DB::transaction(function () use ($account, $paid, $interval, $periodStart, $periodEnd): ?Invoice {
            if (Invoice::query()->where('stripe_invoice_id', $paid->id)->exists()) {
                return null;
            }

            $profile = BillingProfile::query()->find($account->id);
            $series = (string) config('ftdsk.billing.invoice.series');
            $number = $this->numbers->next($series);
            $from = Carbon::createFromTimestampUTC($periodStart)->addSecond();
            $to = Carbon::createFromTimestampUTC($periodEnd);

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
                'buyer_name' => $profile->name ?? $account->email ?? $paid->customerName ?? $paid->email ?? '-',
                'buyer_company_code' => $profile?->company_code,
                'buyer_vat_code' => $profile?->vat_code,
                'buyer_address' => $profile?->address,
                'buyer_country' => $profile->country ?? 'LT',
                'buyer_email' => $account->email ?? $paid->email ?? '',
                'currency' => 'EUR',
                'amount_net' => $paid->amountPaid,
                'vat_rate_bp' => 0,
                'vat_amount' => 0,
                'amount_gross' => $paid->amountPaid,
                'stripe_invoice_id' => $paid->id,
                'stripe_charge_id' => $paid->chargeId,
            ])->save();

            return $invoice;
        });
    }

    /**
     * @return Invoice|null null – šiam grąžinimui dokumentas jau išduotas
     *
     * @throws InvalidArgumentException jei taisoma ne sąskaita, valiuta ne EUR arba kreditinių suma viršytų sąskaitą
     */
    public function credit(Invoice $original, StripeRefund $refund): ?Invoice
    {
        return DB::transaction(function () use ($original, $refund): ?Invoice {
            // Užraktas: du grąžinimai vienu metu nepraeina pro sumos ribą abu.
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($original->id);

            if (Invoice::query()->where('stripe_refund_id', $refund->id)->exists()) {
                return null;
            }

            $credited = (int) Invoice::query()->where('credits_invoice_id', $invoice->id)->sum('amount_gross');

            if ($invoice->kind !== InvoiceKind::Invoice || $refund->currency !== $invoice->currency
                || $refund->amountCents <= 0 || $credited + $refund->amountCents > $invoice->amount_gross) {
                throw new InvalidArgumentException('The refund does not fit the invoice: '.$refund->id);
            }

            $series = (string) config('ftdsk.billing.credit_note.series');
            $number = $this->numbers->next($series);

            $credit = new Invoice;
            $credit->forceFill($invoice->only([
                'account_id', 'service_from', 'service_to', 'interval', 'buyer_type', 'buyer_name', 'buyer_company_code',
                'buyer_vat_code', 'buyer_address', 'buyer_country', 'buyer_email', 'currency', 'stripe_charge_id',
            ]) + [
                'kind' => InvoiceKind::CreditNote,
                'series' => $series,
                'number' => $number,
                'full_number' => $this->numbers->format($series, $number),
                'credits_invoice_id' => $invoice->id,
                'issued_at' => Carbon::now(),
                'amount_net' => $refund->amountCents,
                'vat_rate_bp' => 0,
                'vat_amount' => 0,
                'amount_gross' => $refund->amountCents,
                'stripe_refund_id' => $refund->id,
            ])->save();

            return $credit;
        });
    }
}
