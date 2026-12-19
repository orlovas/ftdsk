@extends('layouts.app')

@section('title', __('billing.title'))
@section('page-class', 'page--narrow')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <h1 class="title">{{ __('billing.title') }}</h1>
    <p>{{ __('billing.return.waiting') }}</p>
    <a class="link" href="{{ route('app.albums') }}">{{ __('billing.return.back') }}</a>
@endsection
