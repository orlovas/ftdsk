@if ($days === 0)
{{ __('plan.mail.lead_ended', ['date' => $date]) }}
@else
{{ __('plan.mail.lead', ['date' => $date]) }}
@endif

{{ __($days === 0 ? 'plan.mail.after_ended' : 'plan.mail.after', ['quota' => $freeQuota, 'mb' => $freeFileMb]) }}
@if ($rawAlbums !== [])

{{ __('plan.mail.raw', ['days' => $rawDays]) }}
@foreach ($rawAlbums as $title)
– {!! $title !!}
@endforeach
@endif
@if ($billingUrl !== null)

{{ __('plan.mail.pay', ['url' => $billingUrl]) }}
@elseif ($contactEmail !== null)

{{ __('plan.mail.contact', ['email' => $contactEmail]) }}
@endif
