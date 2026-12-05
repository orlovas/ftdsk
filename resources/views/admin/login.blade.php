@extends('layouts.app')

@section('title', __('admin.login.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('admin.login.title') }}</h1>

    <form class="form-contents" method="post" action="{{ route('admin.login.store') }}">
        @csrf
        <label class="label" for="admin-email">{{ __('admin.login.email') }}</label>
        <input class="field" id="admin-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username">

        <label class="label" for="admin-password">{{ __('admin.login.password') }}</label>
        <input class="field" id="admin-password" name="password" type="password" required autocomplete="current-password">

        <label class="label" for="admin-code">{{ __('admin.login.code') }}</label>
        <input class="field" id="admin-code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" required autocomplete="one-time-code">

        @error('email')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <button class="button" type="submit">{{ __('admin.login.submit') }}</button>
    </form>
@endsection
