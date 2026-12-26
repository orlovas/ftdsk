@extends('layouts.app')

@section('title', __('register.title'))
@section('page-class', 'page--narrow page--register')

@section('content')
    <h1 class="title display-font">{{ __('register.title') }}</h1>
    <p class="lead">{{ __('register.lead') }}</p>

    <form class="form-contents stack" method="post" action="{{ route('register.store') }}" novalidate>
        @csrf
        <input type="hidden" name="started" value="{{ $started }}">
        @if ($ref ?? null)
            <input type="hidden" name="ref" value="{{ $ref }}">
        @endif
        <div hidden aria-hidden="true">
            <input name="{{ $honeypot }}" type="text" value="" tabindex="-1" autocomplete="off">
        </div>

        <div class="stack stack--tight">
            <label class="label" for="register-email">{{ __('register.email') }}</label>
            <input class="field stack__field" id="register-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email"@error('email') aria-invalid="true" aria-describedby="register-email-error"@enderror>
            @error('email')
                <p class="error" id="register-email-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div class="stack stack--tight">
            <label class="label" for="register-slug">{{ __('register.slug') }}</label>
            <input class="field stack__field" id="register-slug" name="slug" type="text" value="{{ old('slug') }}" required
                   autocomplete="off" autocapitalize="none" spellcheck="false"
                   aria-describedby="register-slug-hint{{ $errors->has('slug') ? ' register-slug-error' : '' }}"@error('slug') aria-invalid="true"@enderror>
            <p class="muted" id="register-slug-hint">{{ __('register.slug_hint', ['address' => App\Support\GalleryLinks::writtenExample(__('ftdsk.slug.placeholder'))]) }}</p>
            @error('slug')
                <p class="error" id="register-slug-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label class="choice__label">
                <input type="checkbox" name="terms" value="1" @checked(old('terms'))@error('terms') aria-invalid="true" aria-describedby="register-terms-error"@enderror>
                <span>{{ __('register.terms_before') }} <a class="legal__link" href="{{ route('legal.terms') }}" target="_blank" rel="noopener">{{ __('ftdsk.legal.terms_link') }}</a> {{ __('ftdsk.legal.and') }} <a class="legal__link" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">{{ __('ftdsk.legal.privacy_link') }}</a></span>
            </label>
            @error('terms')
                <p class="error" id="register-terms-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        @error('form')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <button class="button button--block" type="submit">{{ __('register.submit') }}</button>
    </form>

    <p class="muted"><a class="link" href="{{ route('login') }}">{{ __('register.have_account') }}</a></p>
@endsection
