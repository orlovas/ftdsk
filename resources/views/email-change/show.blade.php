{{-- W5b: GET tik parodo, POST pakeičia (D-208). --}}
@extends('layouts.app')

@section('title', __('ftdsk.email_change.confirm.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.email_change.confirm.title') }}</h1>
    <p>{{ __('ftdsk.email_change.confirm.lead', ['email' => $email]) }}</p>
    <p class="muted">{{ __('ftdsk.email_change.confirm.devices') }}</p>

    <form method="post" action="{{ route('email-change.apply', ['token' => $token]) }}">
        @csrf
        <button class="button" type="submit">{{ __('ftdsk.email_change.confirm.button') }}</button>
    </form>
@endsection
