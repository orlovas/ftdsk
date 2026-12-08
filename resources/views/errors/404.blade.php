@extends('layouts.app')

@section('title', __('ftdsk.errors.not_found.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.errors.not_found.title') }}</h1>
    <p>{{ __('ftdsk.errors.not_found.text') }}</p>
@endsection
