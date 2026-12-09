{{ __('plan.mail.lead', ['date' => $date]) }}

{{ __('plan.mail.after', ['quota' => $freeQuota, 'mb' => $freeFileMb]) }}
@if ($contactEmail !== null)

{{ __('plan.mail.contact', ['email' => $contactEmail]) }}
@endif
