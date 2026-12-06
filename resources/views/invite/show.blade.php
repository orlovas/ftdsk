@extends('layouts.app')

@section('title', __('ftdsk.invite.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.invite.title') }}</h1>
    <p>{{ __('ftdsk.invite.lead') }}</p>

    <p class="muted">{{ __('ftdsk.invite.terms') }} <a class="link" href="{{ route('beta.terms') }}">{{ __('ftdsk.beta_terms.link') }}</a></p>

    <form method="post" action="{{ route('invite.activate', ['token' => $token]) }}">
        @csrf
        <button class="button" type="submit">{{ __('ftdsk.invite.button') }}</button>
    </form>

    <p class="muted">{{ __('ftdsk.invite.devices_left', ['count' => $devicesLeft]) }}</p>
    <p class="muted">{{ __('ftdsk.invite.computer_hint') }}</p>
@endsection
