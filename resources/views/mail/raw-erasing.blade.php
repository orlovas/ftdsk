{{ __('plan.raw_mail.lead', ['date' => $date]) }}

@foreach ($albums as $title)
– {!! $title !!}
@endforeach

{{ __('plan.raw_mail.how') }}
@if ($contactEmail !== null)

{{ __('plan.mail.contact', ['email' => $contactEmail]) }}
@endif
