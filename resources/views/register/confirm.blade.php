@extends('layouts.app')

@section('title', __('register.confirm.title'))
@section('page-class', 'page--narrow page--register')

@section('content')
    <h1 class="title display-font">{{ __('register.confirm.title') }}</h1>
    <p class="lead">{{ __('register.confirm.lead', ['email' => $email]) }}</p>

    <form method="post" action="{{ route('login.activate', ['token' => $token]) }}">
        @csrf
        <button class="button" type="submit">{{ __('register.confirm.button') }}</button>
    </form>
@endsection
