@extends('layouts.app')

@section('title', __('ftdsk.profile.title'))
@section('page-class', 'page--narrow')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <h1 class="title">{{ __('ftdsk.profile.title') }}</h1>
    <p class="muted">{{ __('ftdsk.profile.lead') }}</p>

    @if (session('profile_saved'))
        <p role="status">{{ __('ftdsk.profile.saved') }}</p>
    @endif

    <form class="stack" method="post" action="{{ route('app.profile.update') }}">
        @csrf
        @include('app._profile-field', ['name' => 'display_name', 'inputmode' => 'text', 'label' => __('ftdsk.profile.display_name'), 'hint' => __('ftdsk.profile.display_name_hint')])
        @include('app._profile-field', ['name' => 'website_url', 'inputmode' => 'url', 'label' => __('ftdsk.profile.website'), 'hint' => __('ftdsk.profile.website_hint')])
        @include('app._profile-field', ['name' => 'instagram', 'inputmode' => 'url', 'label' => __('ftdsk.profile.instagram'), 'hint' => __('ftdsk.profile.instagram_hint')])
        @include('app._profile-field', ['name' => 'booking_url', 'inputmode' => 'url', 'label' => __('ftdsk.profile.booking'), 'hint' => __('ftdsk.profile.booking_hint')])
        <div class="stack stack--tight">
            <label class="label" for="profile-locale">{{ __('ftdsk.profile.locale') }}</label>
            <select class="field stack__field" id="profile-locale" name="locale" aria-describedby="profile-locale-hint" @error('locale') aria-invalid="true" @enderror>
                @foreach (\App\Support\Locales::all() as $code)
                    <option value="{{ $code }}" @selected(old('locale', $locale) === $code)>{{ __('ftdsk.profile.locale_names.'.$code) }}</option>
                @endforeach
            </select>
            <p class="muted small" id="profile-locale-hint">{{ __('ftdsk.profile.locale_hint') }}</p>
            @error('locale')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
        </div>
        <button class="button" type="submit">{{ __('ftdsk.profile.save') }}</button>
    </form>

    <p><a class="link" href="{{ route('app.slug') }}">{{ __('ftdsk.profile.address') }}</a></p>
    @if ($account->display_name !== null && $account->slug !== null)
        <p>{{ __('ftdsk.profile.page') }} <a class="link" href="{{ App\Support\GalleryLinks::page($account->slug) }}">{{ App\Support\GalleryLinks::written($account->slug) }}</a></p>
    @endif
    @if ($referralUrl)
        <section class="stack" aria-labelledby="referral-title">
            <h2 id="referral-title">{{ __('ftdsk.referral.title') }}</h2>
            <p class="muted" id="referral-lead">{{ __('ftdsk.referral.lead') }}</p>
            <input class="field stack__field" id="referral-url" type="text" value="{{ $referralUrl }}" readonly aria-labelledby="referral-title" aria-describedby="referral-lead">
            <button class="button button--outline" type="button" id="referral-copy" data-copied="{{ __('ftdsk.referral.copied') }}" data-manual="{{ __('ftdsk.referral.copy_manually') }}" hidden>{{ __('ftdsk.referral.copy') }}</button>
            <p class="muted small" id="referral-copied" role="status"></p>
        </section>
        <script src="{{ asset('js/referral.js') }}?v={{ filemtime(public_path('js/referral.js')) }}" defer></script>
    @endif

    @if ($hasInvoices)
        <p><a class="link" href="{{ route('app.billing.invoices') }}">{{ __('invoice.list.title') }}</a></p>
    @endif
@endsection
