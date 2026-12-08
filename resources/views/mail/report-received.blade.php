{{-- Tekstinis laiškas: be HTML pakeitimų, kad adresas su „&“ liktų toks, kokį įrašė pranešėjas. --}}
@if ($url !== null)
{!! __('ftdsk.report.mail.received', ['url' => $url, 'date' => $date]) !!}
@else
{!! __('ftdsk.report.mail.received_external', ['date' => $date]) !!}
@endif

{{ __('ftdsk.report.mail.signature') }}
