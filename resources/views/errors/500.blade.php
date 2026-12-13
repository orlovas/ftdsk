@extends('layouts.app')

@section('title', __('ftdsk.errors.server_error.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.errors.server_error.title') }}</h1>
    <p>{{ __('ftdsk.errors.server_error.text') }}</p>
@endsection
