@extends('layouts.app')

@section('title', __('ftdsk.errors.gone.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.errors.gone.title') }}</h1>
    <p>{{ __('ftdsk.errors.gone.text') }}</p>
@endsection
