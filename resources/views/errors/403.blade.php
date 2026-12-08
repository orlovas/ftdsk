@extends('layouts.app')

@section('title', __('ftdsk.errors.forbidden.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.errors.forbidden.title') }}</h1>
    <p>{{ __('ftdsk.errors.forbidden.text') }}</p>
@endsection
