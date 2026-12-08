@extends('layouts.app')

@section('title', __('ftdsk.email_change.unusable.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.email_change.unusable.title') }}</h1>
    <p>{{ __('ftdsk.email_change.unusable.'.$reason) }}</p>
@endsection
