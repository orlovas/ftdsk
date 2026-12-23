@extends('layouts.gallery')

@section('title', $album->title)

@section('body_class', 'viewer')
@section('viewport', 'width=device-width, initial-scale=1, viewport-fit=cover')

@if ($next !== null)
    @section('head')
        <link rel="prefetch" href="{{ $next['view'] }}">
    @endsection
@endif

@section('content')
    <main class="viewer__frame">
        <img class="viewer__thumb" src="{{ $tile['thumb'] }}" style="{{ $tile['style'] }}" alt="">
        <img class="viewer__image" src="{{ $tile['view'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" style="{{ $tile['style'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => \Illuminate\Support\Number::format($number)]) }}">
    </main>

    {{-- Valdikliai guli virš kadro; kur kuris atsiduria telefone, gulsčiame telefone ir kompiuteryje – tik ftdsk.css. --}}
    <div @class(['viewer__chrome', 'viewer__chrome--no-marks' => $favorites === null, 'viewer__chrome--no-download' => $download === null])>
        <a class="link viewer__back" href="{{ $back }}">{{ __('ftdsk.gallery.back') }}</a>
        <div class="viewer__info">
            <div class="viewer__report">
                @include('gallery.partials.report-link')
            </div>
            <span class="viewer__position">{{ __('ftdsk.gallery.position', ['number' => \Illuminate\Support\Number::format($number), 'count' => \Illuminate\Support\Number::format($count)]) }}</span>
        </div>
        @if ($favorites !== null)
            <div class="viewer__mark">
                @include('gallery.partials.heart', ['photoId' => $tile['id'], 'photoNumber' => $number])
                <span class="viewer__tally">
                    <span class="favorites__counter" id="favorites-counter" hidden></span>
                    <span class="favorites__submitted" id="favorites-submitted" role="status" hidden>{{ __('guests.gallery.submitted_short') }}</span>
                </span>
                <button class="link link--button favorites__email" type="button" id="favorites-email" hidden></button>
            </div>
            @include('gallery.partials.favorites-bar')
        @endif
        @if ($download !== null)
            {{-- D-283: du atsisiuntimai – originalas (photo.js: telefono meniu „Pasidalinti“) ir 2048 px (paprasta nuoroda).
                 Mažą eilutę po pavadinimu rodo tik telefono lapas, užrašą prieš nuorodas – tik kompiuteris (ftdsk.css). --}}
            @php($note = fn (string $size, ?int $bytes): string => $bytes === null ? $size : $size.' · '.\Illuminate\Support\Number::fileSize($bytes, maxPrecision: 1))
            <span class="viewer__lead">{{ __('ftdsk.gallery.download_lead') }}</span>
            <button class="link link--button viewer__get" type="button" id="viewer-get" aria-haspopup="dialog" aria-expanded="false" hidden>{{ __('ftdsk.gallery.download_menu') }}</button>
            <div class="viewer__backdrop" id="viewer-backdrop" hidden></div>
            <span class="viewer__downloads" id="viewer-downloads">
                <a class="link viewer__save" id="photo-save" href="{{ $download }}" rel="nofollow"@if ($pin['needs']['original'] ?? false) data-needs-pin @endif><span class="viewer__name">{{ __('ftdsk.gallery.save') }}</span><span class="viewer__note">{{ $note(__('ftdsk.gallery.zip.note_original'), $tile['bytes'] ?? null) }}</span></a>
                @if ($webSize !== null)
                    <a class="link viewer__web" href="{{ $webSize }}" rel="nofollow"@if ($pin['needs']['web'] ?? false) data-needs-pin @endif><span class="viewer__name">{{ __('ftdsk.gallery.save_web') }}</span><span class="viewer__note">{{ $note(__('ftdsk.gallery.zip.note_web', ['size' => config('ftdsk.processing.variants.web.size')]), $tile['webBytes'] ?? null) }}</span></a>
                @endif
                <button class="link link--button viewer__cancel" type="button" id="viewer-cancel" hidden>{{ __('ftdsk.gallery.download_cancel') }}</button>
            </span>
        @endif
        <nav class="viewer__nav" aria-label="{{ __('ftdsk.gallery.neighbours') }}">
            @if ($previous !== null)
                <a class="link viewer__prev" href="{{ $previous['url'] }}" rel="prev">{{ __('ftdsk.gallery.previous') }}</a>
            @endif
            @if ($next !== null)
                <a class="link viewer__next" href="{{ $next['url'] }}" rel="next">{{ __('ftdsk.gallery.next') }}</a>
            @endif
        </nav>
    </div>

    @if ($favorites !== null)
        @include('gallery.partials.favorites', ['page' => 'photo'])
    @endif
    <script type="application/json" id="viewer-config">@json(config('ftdsk.viewer'))</script>
    @if ($download !== null)
        <script type="application/json" id="photo-config">@json($script)</script>
        <script src="{{ asset('js/photo.js') }}" defer></script>
        <script src="{{ asset('js/download-sheet.js') }}" defer></script>
    @endif
    <script src="{{ asset('js/viewer.js') }}" defer></script>
    <script src="{{ asset('js/gestures.js') }}" defer></script>
    @isset($pin)
        @include('gallery.partials.pin-dialog', ['photoNumber' => $number])
    @endisset
@endsection
