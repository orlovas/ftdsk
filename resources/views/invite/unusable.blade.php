@extends('layouts.app')

@section('title', __('ftdsk.invite.unusable.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.invite.unusable.title') }}</h1>
    <p>{{ __('ftdsk.invite.unusable.'.$reason) }}</p>
    @if ($reason === 'email_login')
        <a class="link" href="{{ route('login') }}">{{ __('ftdsk.login.link') }}</a>
    @endif
@endsection
