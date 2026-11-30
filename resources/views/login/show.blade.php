@extends('layouts.app')

@section('title', __('ftdsk.login.confirm.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.login.confirm.title') }}</h1>
    <p>{{ __('ftdsk.login.confirm.lead', ['email' => $email]) }}</p>

    @foreach ($replaced as $device)
        <p class="muted">{{ __('ftdsk.login.confirm.replaces', [
            'max' => config('ftdsk.device.max_per_account'),
            'device' => $device->user_agent ?? __('ftdsk.devices.unknown'),
            'when' => $device->last_seen_at?->copy()->setTimezone((string) config('ftdsk.display_timezone'))->format('Y-m-d H:i') ?? '—',
        ]) }}</p>
    @endforeach

    <form method="post" action="{{ route('login.activate', ['token' => $token]) }}">
        @csrf
        <button class="button" type="submit">{{ __('ftdsk.login.confirm.button') }}</button>
    </form>
@endsection
