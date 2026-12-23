@extends('layouts.app')

@section('title', __('ftdsk.devices.title'))

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <h1 class="title">{{ __('ftdsk.devices.title') }}</h1>
    <p class="muted">{{ __('ftdsk.devices.lead') }}</p>
    @if ($idleDays !== null)
        <p class="muted small">{{ __('ftdsk.devices.idle_note', ['days' => $idleDays]) }}</p>
    @endif

    <ul class="rows">
        @foreach ($devices as $device)
            <li class="rows__item">
                <div class="rows__main">
                    <span>{{ $device->user_agent ?? __('ftdsk.devices.unknown') }}</span>
                    @if ($device->id === $currentId)
                        <span class="muted">({{ __('ftdsk.devices.current') }})</span>
                    @endif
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

    <p class="muted small">{{ __('ftdsk.devices.tokens_note') }} <a class="link" href="{{ route('app.lightroom') }}">{{ __('lightroom.title') }}</a>.</p>
@endsection
