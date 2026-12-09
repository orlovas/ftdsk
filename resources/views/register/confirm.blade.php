@extends('layouts.app')

@section('title', __('register.confirm.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('register.confirm.title') }}</h1>
    <p>{{ __('register.confirm.lead', ['email' => $email]) }}</p>

    <form method="post" action="{{ route('login.activate', ['token' => $token]) }}">
        @csrf
        <button class="button" type="submit">{{ __('register.confirm.button') }}</button>
    </form>
@endsection
