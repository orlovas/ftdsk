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
                <span class="favorites__counter" id="favorites-counter" hidden></span>
                <span class="favorites__submitted" id="favorites-submitted" role="status" hidden>{{ __('guests.gallery.submitted_short') }}</span>
                <button class="link link--button favorites__email" type="button" id="favorites-email" hidden></button>
                @include('gallery.partials.heart', ['photoId' => $tile['id'], 'photoNumber' => $number])
            @endif
        </span>
    </header>
    @if ($favorites !== null)
        @include('gallery.partials.favorites-bar')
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
                <a class="link viewer__save" id="photo-save" href="{{ $download }}" rel="nofollow"@if ($pin['needs']['original'] ?? false) data-needs-pin @endif>{{ __('ftdsk.gallery.save') }}</a>
                @if ($webSize !== null)
                    <a class="link" href="{{ $webSize }}" rel="nofollow"@if ($pin['needs']['web'] ?? false) data-needs-pin @endif>{{ __('ftdsk.gallery.save_web') }}</a>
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
    @isset($pin)
        @include('gallery.partials.pin-dialog', ['photoNumber' => $number])
    @endisset
@endsection
