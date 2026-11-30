@extends('layouts.app')

@section('title', __('ftdsk.login.unusable.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.login.unusable.title') }}</h1>
    <p>{{ __('ftdsk.login.unusable.'.$reason) }}</p>
@endsection
