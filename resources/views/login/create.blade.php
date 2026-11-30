@extends('layouts.app')

@section('title', __('ftdsk.login.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.login.title') }}</h1>
    <p>{{ __('ftdsk.login.lead') }}</p>

    <form class="form-contents" method="post" action="{{ route('login.send') }}">
        @csrf
        <div class="field-group">
            <label class="label" for="login-email">{{ __('ftdsk.email.label') }}</label>
            <input class="field" id="login-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
            @error('email')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <button class="button" type="submit">{{ __('ftdsk.login.send') }}</button>
        </div>
    </form>

    <p class="muted">{{ __('ftdsk.home.text') }}</p>
@endsection
