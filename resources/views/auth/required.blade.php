@extends('layouts.app')

@section('title', __('ftdsk.auth.required.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.auth.required.title') }}</h1>
    <p>{{ __('ftdsk.auth.required.text') }}</p>
    <a class="link" href="{{ route('login') }}">{{ __('ftdsk.login.link') }}</a>
@endsection
