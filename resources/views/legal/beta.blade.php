@extends('layouts.app')

@section('title', __('ftdsk.beta_terms.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.beta_terms.title') }}</h1>
    <p class="muted">{{ __('ftdsk.beta_terms.updated') }}</p>

    @foreach (__('ftdsk.beta_terms.sections') as $section)
        <h2>{{ $section['title'] }}</h2>
        <p>{{ $section['text'] }}</p>
    @endforeach
@endsection
