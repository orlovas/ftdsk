@extends('layouts.gallery')

@section('title', $album->title)

@section('body_class', 'viewer')

@if ($next !== null)
    @section('head')
        <link rel="prefetch" href="{{ $next['view'] }}">
    @endsection
@endif

@section('content')
    <header class="bar">
        <a class="link" href="{{ $back }}">{{ __('ftdsk.gallery.back') }}</a>
        <span class="viewer__meta">
            <span>{{ __('ftdsk.gallery.position', ['number' => \Illuminate\Support\Number::format($number), 'count' => \Illuminate\Support\Number::format($count)]) }}</span>
            @if ($favorites !== null)
                <button class="link link--button" type="button" id="favorites-email" hidden></button>
                <button class="heart" type="button" data-heart="{{ $tile['id'] }}" aria-pressed="false" aria-label="{{ __('guests.gallery.mark', ['number' => \Illuminate\Support\Number::format($number)]) }}" hidden>
                    <svg class="heart__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
                </button>
            @endif
        </span>
    </header>
    @if ($favorites !== null)
        <div class="favorites__bar" id="favorites-bar" hidden>
            <p class="favorites__status" id="favorites-status" role="status" hidden></p>
            <button class="link link--button" type="button" id="favorites-reload" hidden>{{ __('guests.gallery.reload') }}</button>
        </div>
    @endif

    <main class="viewer__frame">
        <img class="viewer__image" src="{{ $tile['view'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" style="{{ $tile['style'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => \Illuminate\Support\Number::format($number)]) }}">
    </main>

    <nav class="bar viewer__nav" aria-label="{{ __('ftdsk.gallery.neighbours') }}">
        @if ($previous !== null)
            <a class="link viewer__prev" href="{{ $previous['url'] }}" rel="prev">{{ __('ftdsk.gallery.previous') }}</a>
        @endif
        @if ($download !== null)
            {{-- D-283: du atsisiuntimai – originalas (photo.js: telefono meniu „Pasidalinti“) ir web size (paprasta nuoroda). --}}
            <span class="viewer__downloads">
                <a class="link viewer__save" id="photo-save" href="{{ $download }}" rel="nofollow">{{ __('ftdsk.gallery.save') }}</a>
                @if ($webSize !== null)
                    <a class="link" href="{{ $webSize }}" rel="nofollow">{{ __('ftdsk.gallery.save_web') }}</a>
                @endif
            </span>
        @endif
        @if ($next !== null)
            <a class="link viewer__next" href="{{ $next['url'] }}" rel="next">{{ __('ftdsk.gallery.next') }}</a>
        @endif
    </nav>

    <footer class="gallery__footer">
        @include('gallery.partials.report-link')
    </footer>

    @if ($favorites !== null)
        @include('gallery.partials.favorites', ['page' => 'photo'])
    @endif
    @if ($download !== null)
        <script type="application/json" id="photo-config">@json($script)</script>
        <script src="{{ asset('js/photo.js') }}" defer></script>
    @endif
@endsection
