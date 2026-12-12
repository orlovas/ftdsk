@extends('layouts.gallery')

@section('title', $album->title)

@section('content')
    <main class="page page--narrow">
        <h1 class="title">{{ $album->title }}</h1>
        <p class="muted">{{ __('ftdsk.gallery.raw.lead') }}</p>
        @include('partials.raw-download')
        <a class="link" href="{{ $back }}">{{ __('ftdsk.gallery.back') }}</a>
    </main>
@endsection
