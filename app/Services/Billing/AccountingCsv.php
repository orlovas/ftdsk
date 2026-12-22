<?php

namespace App\Services\Billing;

use App\Exceptions\PaymentGatewayFailed;
use App\Models\Invoice;
use App\Services\PaymentGateway;
use App\Support\BalanceEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Mėnesio CSV buhalterijai (D-477, D-490): mūsų dokumentai iš `invoices` ir Stripe balanso judėjimas (mokesčiai, grąžinimai,
 * išmokėjimai) iš Stripe tuo metu – pas mus jis nesaugomas. Mėnuo – Vilniaus laiku, kaip data dokumente. Dokumentų ir Stripe
 * sumos – skirtinguose stulpeliuose, kad stulpelį susumavus niekas nebūtų dukart. Skirtukas „;“, trupmena su kableliu:
 * taip CSV atidaro lietuviškas Excel.
 */
final class AccountingCsv
{
    private const array FEES = ['stripe_fee', 'stripe_fx_fee', 'tax_fee'];

    public function __construct(private readonly PaymentGateway $gateway) {}

    /**
     * @param  string  $month  YYYY-MM, jau patikrintas
     *
     * @throws PaymentGatewayFailed Stripe neatsakė: dalinio failo nėra
     */
    public function build(string $month): string
    {
        $from = Carbon::parse($month.'-01 00:00:00', $this->timezone());
        $to = $from->copy()->addMonth();
        $entries = $this->gateway->balanceEntries($from, $to);

        $documents = Invoice::query()->with(['account:id,referred_by', 'credits:id,full_number'])
            ->where('issued_at', '>=', $from->copy()->utc())->where('issued_at', '<', $to->copy()->utc())
            ->orderBy('issued_at')->orderBy('id')->get();
        $related = $this->related($entries);

        $rows = [
            array_values((array) __('admin.accounting.columns')),
            ...$documents->map(fn (Invoice $invoice): array => $this->document($invoice))->all(),
            ...array_map(fn (BalanceEntry $entry): array => $this->stripe($entry, $related->get($entry->sourceId ?? '') ?? $related->get($entry->stripeInvoiceId ?? '')), $entries),
        ];

        $file = fopen('php://temp', 'r+b') ?: throw new RuntimeException('No memory for the accounting file.');
        // BOM: be jo Excel lietuviškas raides skaito ne UTF-8.
        fwrite($file, "\u{FEFF}");
        foreach ($rows as $row) {
            fputcsv($file, array_map($this->cell(...), $row), ';', '"', '', "\r\n");
        }
        rewind($file);

        return (string) stream_get_contents($file);
    }

    /**
     * Mūsų dokumentai pagal Stripe id. Ne pagal `stripe_charge_id`: naujesnės API vebhukas jo dažnai neturi, o sąskaitos ir
     * grąžinimo id yra visada. Dokumentas gali būti ir kito mėnesio (vidurnaktis, uždelstas vebhukas, ginčas).
     *
     * @param  list<BalanceEntry>  $entries
     * @return Collection<string, Invoice>
     */
    private function related(array $entries): Collection
    {
        $ids = array_filter(array_merge(array_column($entries, 'sourceId'), array_column($entries, 'stripeInvoiceId')));
        $found = new Collection;

        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (Invoice::query()->with('account:id,referred_by')->whereIn('stripe_invoice_id', $chunk)->orWhereIn('stripe_refund_id', $chunk)->get() as $invoice) {
                $found->put($this->source($invoice), $invoice);
            }
        }

        return $found;
    }

    private function source(Invoice $invoice): string
    {
        return (string) ($invoice->stripe_refund_id ?? $invoice->stripe_invoice_id);
    }

    /**
     * @return list<string|int>
     */
    private function document(Invoice $invoice): array
    {
        $sign = $invoice->signedCents() < 0 ? -1 : 1;

        return [
            (string) __('invoice.title.'.$invoice->kind->value, locale: (string) config('ftdsk.billing.invoice.locale')), $invoice->issuedOn(), $invoice->full_number, $invoice->credits->full_number ?? '',
            $invoice->buyer_name, (string) $invoice->buyer_company_code, (string) $invoice->buyer_vat_code, (string) $invoice->buyer_address, $invoice->buyer_country,
            $invoice->service_from->format('Y-m-d'), $invoice->service_to->format('Y-m-d'),
            $sign * $invoice->amount_net, $sign * $invoice->vat_amount, $invoice->signedCents(), '', '', '',
            $invoice->currency, $this->source($invoice), (string) $invoice->account?->referred_by,
        ];
    }

    /**
     * @return list<string|int>
     */
    private function stripe(BalanceEntry $entry, ?Invoice $invoice): array
    {
        $types = (array) __('admin.accounting.stripe');
        // Atskirą savo mokestį Stripe rašo kaip neigiamą sumą be fee: perkeliama, kad mokesčių stulpelio suma būtų visi mokesčiai.
        $moved = in_array($entry->type, self::FEES, true) ? $entry->amountCents : 0;

        return [
            'Stripe: '.($types[$entry->type] ?? $entry->type), Carbon::createFromTimestamp($entry->createdAt, $this->timezone())->format('Y-m-d'), $invoice->full_number ?? '',
            '', '', '', '', '', '', '', '', '', '', '', $entry->amountCents - $moved, $entry->feeCents - $moved, $entry->netCents,
            $entry->currency, (string) $entry->sourceId, (string) $invoice?->account?->referred_by,
        ];
    }

    /** Sveikas skaičius – centai. Pirkėjo įrašytas tekstas negali tapti Excel formule. */
    private function cell(string|int $value): string
    {
        if (is_int($value)) {
            return number_format($value / 100, 2, ',', '');
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    private function timezone(): string
    {
        return (string) config('ftdsk.display_timezone');
    }
}
