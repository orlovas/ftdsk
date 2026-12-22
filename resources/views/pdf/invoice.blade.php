{{-- Sąskaitos ir kreditinio dokumento PDF (App\Services\Billing\InvoicePdf). Išorinių failų nėra: dompdf jų nekrauna. --}}
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->full_number }}</title>
    <style>
        @page { margin: 20mm; }
        body { font-family: "DejaVu Sans"; font-size: 10pt; line-height: 1.4; }
        h1 { font-size: 16pt; margin: 0 0 4mm; }
        h2 { font-size: 10pt; margin: 0 0 1mm; }
        p { margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10mm; }
        th, td { text-align: left; vertical-align: top; padding: 2mm 2mm 2mm 0; }
        /* Ilgas el. paštas ar vardas be tarpų laužomas: išleisto dokumento pataisyti nebegalima. */
        .parties { table-layout: fixed; }
        .parties td { width: 50%; word-wrap: break-word; }
        .lines th, .lines td { border-bottom: 0.3mm solid; }
        .lines .number { text-align: right; white-space: nowrap; }
        .notes { margin-top: 10mm; }
    </style>
</head>
<body>
    <h1>{{ __('invoice.title.'.$invoice->kind->value, [], $locale) }}</h1>
    @if ($draft)
        <p><strong>{{ __('invoice.draft', [], $locale) }}</strong></p>
    @endif
    <p>{{ __('invoice.number', ['number' => $invoice->full_number], $locale) }}</p>
    <p>{{ __('invoice.issued', ['date' => $issued], $locale) }}</p>
    @if ($original !== null)
        <p>{{ __('invoice.credits', ['number' => $original->full_number, 'date' => $originalIssued], $locale) }}</p>
    @endif

    <table class="parties">
        <tr>
            <td>
                <h2>{{ __('invoice.seller', [], $locale) }}</h2>
                <p>{{ $seller['name'] }}</p>
                <p>{{ __('invoice.company_code', ['code' => $seller['code']], $locale) }}</p>
                <p>{{ $seller['address'] }}</p>
                <p>{{ $seller['email'] }}</p>
            </td>
            <td>
                <h2>{{ __('invoice.buyer', [], $locale) }}</h2>
                <p>{{ $invoice->buyer_name }}</p>
                @if ($invoice->buyer_company_code !== null)
                    <p>{{ __('invoice.buyer_code', ['code' => $invoice->buyer_company_code], $locale) }}</p>
                @endif
                @if ($invoice->buyer_vat_code !== null)
                    <p>{{ __('invoice.vat_code', ['code' => $invoice->buyer_vat_code], $locale) }}</p>
                @endif
                @if ($invoice->buyer_address !== null)
                    <p>{{ $invoice->buyer_address }}</p>
                @endif
                <p>{{ $country }}</p>
                <p>{{ $invoice->buyer_email }}</p>
            </td>
        </tr>
    </table>

    <table class="lines">
        <tr>
            <th>{{ __('invoice.service', [], $locale) }}</th>
            <th class="number">{{ __('invoice.quantity', [], $locale) }}</th>
            <th class="number">{{ __('invoice.price', [], $locale) }}</th>
            <th class="number">{{ __('invoice.amount', [], $locale) }}</th>
        </tr>
        <tr>
            <td>
                {{ __('invoice.item.'.$invoice->interval->value, [], $locale) }}<br>
                {{ __('invoice.period', ['from' => $invoice->service_from->format('Y-m-d'), 'to' => $invoice->service_to->format('Y-m-d')], $locale) }}
            </td>
            <td class="number">1</td>
            <td class="number">{{ $amount }}</td>
            <td class="number">{{ $amount }}</td>
        </tr>
        <tr>
            <th colspan="3" class="number">{{ __('invoice.total', [], $locale) }}</th>
            <th class="number">{{ $amount }}</th>
        </tr>
    </table>

    <div class="notes">
        <p>{{ __('invoice.no_vat', ['company' => $seller['name']], $locale) }}</p>
        <p>{{ __('invoice.payment.'.$invoice->kind->value, [], $locale) }}</p>
    </div>
</body>
</html>
