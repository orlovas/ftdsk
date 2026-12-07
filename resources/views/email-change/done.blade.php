@extends('layouts.app')

@section('title', __('ftdsk.email_change.done.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.email_change.done.title') }}</h1>
    <p>{{ __('ftdsk.email_change.done.text') }}</p>
    <a class="link" href="{{ route('login') }}">{{ __('ftdsk.login.link') }}</a>
@endsection
