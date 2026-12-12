{{ __('plan.mail.lead', ['date' => $date]) }}

{{ __('plan.mail.after', ['quota' => $freeQuota, 'mb' => $freeFileMb]) }}
@if ($rawAlbums !== [])

{{ __('plan.mail.raw', ['days' => $rawDays]) }}
@foreach ($rawAlbums as $title)
– {!! $title !!}
@endforeach
@endif
@if ($contactEmail !== null)

{{ __('plan.mail.contact', ['email' => $contactEmail]) }}
@endif
