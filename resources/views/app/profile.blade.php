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
        <button class="button" type="submit">{{ __('ftdsk.profile.save') }}</button>
    </form>

    @if ($hasInvoices)
        <p><a class="link" href="{{ route('app.billing.invoices') }}">{{ __('invoice.list.title') }}</a></p>
    @endif
@endsection
