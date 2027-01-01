@extends('layouts.app')

@section('title', __('ftdsk.home.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.home.title') }}</h1>
    <p class="muted">{{ __('ftdsk.home.text') }}</p>
    <a class="button button--start" href="{{ route('register') }}">{{ __('landing.cta.start_free') }}</a>
    <a class="link" href="{{ route('login') }}">{{ __('ftdsk.login.link') }}</a>
    <p class="muted"><a class="link" href="{{ route('legal.terms') }}">{{ __('ftdsk.legal.terms_title') }}</a> · <a class="link" href="{{ route('legal.privacy') }}">{{ __('ftdsk.legal.privacy_title') }}</a></p>
@endsection
