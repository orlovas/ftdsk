@extends('layouts.app')

@section('title', __('ftdsk.errors.too_many_requests.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.errors.too_many_requests.title') }}</h1>
    <p>{{ __('ftdsk.errors.too_many_requests.text') }}</p>
@endsection
