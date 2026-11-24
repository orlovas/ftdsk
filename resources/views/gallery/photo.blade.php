@extends('layouts.gallery')

@section('title', $album->title)

@section('body_class', 'viewer')

@if ($next !== null)
    @section('head')
        <link rel="prefetch" href="{{ $next['view'] }}">
    @endsection
@endif

@section('content')
    <header class="viewer__bar">
        <a class="viewer__link" href="{{ $back }}">{{ __('ftdsk.gallery.back') }}</a>
        <p>{{ __('ftdsk.gallery.position', ['number' => $number, 'count' => $count]) }}</p>
    </header>

    <main class="viewer__frame">
        <img class="viewer__image" src="{{ $tile['view'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" style="--ratio: {{ $tile['ratio'] }}@if ($tile['color'] !== null); background-color: {{ $tile['color'] }}@endif" alt="{{ __('ftdsk.gallery.photo', ['number' => $number]) }}">
    </main>

    <nav class="viewer__bar" aria-label="{{ __('ftdsk.gallery.neighbours') }}">
        @if ($previous !== null)
            <a class="viewer__link" href="{{ $previous['url'] }}" rel="prev">{{ __('ftdsk.gallery.previous') }}</a>
        @endif
        @if ($next !== null)
            <a class="viewer__link viewer__next" href="{{ $next['url'] }}" rel="next">{{ __('ftdsk.gallery.next') }}</a>
        @endif
    </nav>
@endsection
