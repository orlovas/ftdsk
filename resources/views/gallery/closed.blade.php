@extends('layouts.gallery')

@section('title', $album->title)

@section('content')
    <main class="page page--narrow">
        <h1 class="title">{{ $album->title }}</h1>
        <p class="muted">{{ __('ftdsk.gallery.closed') }}</p>
    </main>
    <footer class="gallery__footer">
        @include('gallery.partials.report-link')
        @include('gallery.partials.locale')
    </footer>
@endsection
