{!! __('invoice.mail.'.$kind->value.'.text', ['number' => $number]) !!}
@if ($cabinet)

{!! __('invoice.mail.cabinet', ['url' => route('app.billing.invoices')]) !!}
@endif

{!! __('ftdsk.report.mail.signature') !!}
