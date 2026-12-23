@extends('layouts.app')

@section('title', __('ftdsk.invite.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.invite.title') }}</h1>
    <p>{{ __('ftdsk.invite.lead') }}</p>

    <p class="muted">{{ __('ftdsk.invite.terms') }} <a class="legal__link" href="{{ route('legal.terms') }}" target="_blank" rel="noopener">{{ __('ftdsk.legal.terms_link') }}</a> {{ __('ftdsk.legal.and') }} <a class="legal__link" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">{{ __('ftdsk.legal.privacy_link') }}</a></p>

    <form class="stack stack--tight" method="post" action="{{ route('invite.activate', ['token' => $token]) }}">
        @csrf
        @if ($needsEmail)
            <label class="label" for="invite-email">{{ __('ftdsk.email.label') }}</label>
            <p class="muted small" id="invite-email-hint">{{ __('ftdsk.invite.email_hint') }}</p>
            <input class="field stack__field" id="invite-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" aria-describedby="invite-email-hint">
            @error('email')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
        @endif
        <button class="button" type="submit">{{ __('ftdsk.invite.button') }}</button>
    </form>

    <p class="muted">{{ __('ftdsk.invite.devices_left', ['count' => $devicesLeft]) }}</p>
    <p class="muted">{{ __('ftdsk.invite.computer_hint') }}</p>
@endsection
