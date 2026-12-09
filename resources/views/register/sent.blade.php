@extends('layouts.app')

@section('title', __('register.sent.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('register.sent.title') }}</h1>
    <p>{{ __('register.sent.text', ['email' => $email, 'minutes' => $minutes]) }}</p>
    <p class="muted">{{ __('register.sent.missing') }}</p>
    <a class="link" href="{{ route('register') }}">{{ __('register.sent.again') }}</a>
@endsection
