@extends('layouts.app')

@section('title', __('ftdsk.errors.expired.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.errors.expired.title') }}</h1>
    <p>{{ __('ftdsk.errors.expired.text') }}</p>
@endsection
