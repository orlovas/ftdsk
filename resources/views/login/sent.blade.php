@extends('layouts.app')

@section('title', __('ftdsk.login.sent.title'))
@section('page-class', 'page--narrow')

@section('content')
    @include('partials.art.mail')
    <h1 class="title display-font">{{ __('ftdsk.login.sent.title') }}</h1>
    <p>{{ __('ftdsk.login.sent.text', ['email' => $email, 'minutes' => $minutes]) }}</p>
    <p class="muted">{{ __('ftdsk.login.sent.missing') }}</p>
    <a class="link" href="{{ route('login') }}">{{ __('ftdsk.login.sent.again') }}</a>
@endsection
