@extends('layouts.app')

@section('title', __('ftdsk.beta_terms.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.beta_terms.title') }}</h1>
    <p class="muted">{{ __('ftdsk.beta_terms.updated') }} {{ $provider }}</p>

    @php($notice = __('ftdsk.beta_terms.translation_notice'))
    @if ($notice !== '')
        <p class="muted"><em>{{ $notice }}</em></p>
    @endif

    @foreach (__('ftdsk.beta_terms.sections') as $section)
        <h2>{{ $section['title'] }}</h2>
        {{-- Tekstas escape'inamas visas; tik „:report“ pakeičiamas nuoroda į formą /pranesti (D-273). --}}
        <p>{!! str_replace(':report', $reportLink, e($section['text'])) !!}</p>
    @endforeach
@endsection
