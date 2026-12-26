@extends('layouts.account-form')

@section('title', __('ftdsk.devices.title'))
@section('lead')
    {{ __('ftdsk.devices.lead') }}
    @if ($idleDays !== null)
        {{ __('ftdsk.devices.idle_note', ['days' => $idleDays]) }}
    @endif
@endsection

@section('form')
    @foreach ([[__('ftdsk.devices.current'), $devices->where('id', $currentId)], [__('ftdsk.devices.others'), $devices->where('id', '!=', $currentId)]] as [$heading, $group])
        @if ($group->isNotEmpty())
            <section class="form__group" aria-labelledby="devices-{{ $loop->iteration }}">
                <h2 class="form__label" id="devices-{{ $loop->iteration }}">{{ $heading }}</h2>
                <ul class="rows form__content">
                    @foreach ($group as $device)
                        <li class="rows__item">
                            <div class="rows__main form__fact">
                                <span>{{ $device->user_agent ?? __('ftdsk.devices.unknown') }}</span>
                                @if ($device->last_seen_at !== null)
                                    <span class="muted small">{{ __('ftdsk.devices.last_seen', ['when' => \App\Support\DisplayTime::format($device->last_seen_at)]) }}</span>
                                @endif
                            </div>
                            <form method="post" action="{{ route('app.devices.revoke', ['device' => $device->id]) }}">
                                @csrf
                                <button class="link link--button" type="submit">{{ __('ftdsk.devices.revoke') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach

    <p class="muted small form__after">{{ __('ftdsk.devices.tokens_note') }} <a class="link" href="{{ route('app.lightroom') }}">{{ __('lightroom.title') }}</a>.</p>
@endsection
