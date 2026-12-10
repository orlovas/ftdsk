@extends('layouts.app')

@section('title', __('ftdsk.login.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.login.title') }}</h1>
    <p>{{ __('ftdsk.login.lead') }}</p>

    <form class="form-contents" method="post" action="{{ route('login.send') }}">
        @csrf
        <label class="label" for="login-email">{{ __('ftdsk.email.label') }}</label>
        <div class="split">
            <input class="field" id="login-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
            <button class="button" type="submit">{{ __('ftdsk.login.send') }}</button>
        </div>
        @error('email')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror
    </form>

    <p class="muted">{{ __('ftdsk.home.text') }}</p>
    <p class="muted"><a class="link" href="{{ route('register') }}">{{ __('register.no_account') }}</a></p>
@endsection
