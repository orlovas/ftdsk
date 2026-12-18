@extends('layouts.gallery')

@section('title', $album->title)

@section('content')
    @if ($cover === null)
        <main class="gallery__empty">
            <h1 class="title">{{ $album->title }}</h1>
            <p class="muted">{{ __('ftdsk.gallery.empty') }}</p>
            @include('gallery.partials.report-link')
        </main>
        <footer class="gallery__footer">
            @include('gallery.partials.locale')
        </footer>
    @else
        <header class="cover" data-cover-id="{{ $cover['id'] }}" @if ($cover['color'] !== null) style="background-color: {{ $cover['color'] }}" @endif>
            <img class="cover__image" src="{{ $cover['view'] }}" width="{{ $cover['width'] }}" height="{{ $cover['height'] }}" alt="" fetchpriority="high">
        </header>

        <main class="gallery__main">
            <div class="gallery__head">
                <h1 class="title">{{ $album->title }}</h1>
                <div class="gallery__meta">
                    @if ($album->shot_on !== null)
                        <time class="muted" datetime="{{ $album->shot_on->format('Y-m-d') }}">{{ $album->shot_on->format('Y-m-d') }}</time>
                    @endif
                    <span class="muted">{{ trans_choice('ftdsk.gallery.count', $tiles->count(), ['count' => \Illuminate\Support\Number::format($tiles->count())]) }}</span>
                    <button class="link link--button" type="button" data-slideshow-open hidden>{{ __('ftdsk.gallery.slideshow.start') }}</button>
                    @if ($zip !== null)
                        <a class="link" href="{{ $zip }}" rel="nofollow">{{ __('ftdsk.gallery.zip.download') }}</a>
                    @endif
                    @if ($favorites !== null)
                        <button class="link link--button" type="button" id="favorites-email" hidden></button>
                    @endif
                </div>
            </div>

            @if ($favorites !== null)
                <div class="favorites__bar" id="favorites-bar" hidden>
                    <p class="favorites__status" id="favorites-status" role="status" hidden></p>
                    <button class="link link--button" type="button" id="favorites-reload" hidden>{{ __('guests.gallery.reload') }}</button>
                </div>
            @endif

            @if ($anchors !== [])
                <nav class="gallery__sections" aria-label="{{ __('ftdsk.gallery.sections') }}">
                    @foreach ($anchors as $name => $anchor)
                        <a class="link" href="#{{ $anchor }}">{{ $name }}</a>
                    @endforeach
                </nav>
            @endif

            {{-- Numeracija eina per visus skyrius: raktas – vieta bendrame sąraše, kaip nuotraukos puslapyje. --}}
            @foreach ($tiles->groupBy('section', preserveKeys: true) as $name => $inSection)
                @if ((string) $name !== '')
                    <div class="gallery__section-head">
                        <h2 class="gallery__section title" id="{{ $anchors[$name] }}">{{ $name }}</h2>
                        <button class="link link--button" type="button" data-slideshow-open data-slideshow-section="{{ $name }}" hidden>{{ __('ftdsk.gallery.slideshow.start') }}</button>
                    </div>
                @endif
                <ul class="grid" data-section="{{ (string) $name }}">
                    @foreach ($inSection as $index => $tile)
                        <li class="grid__item" id="{{ $tile['id'] }}" style="{{ $tile['style'] }}">
                            <a class="grid__link" href="{{ $tile['url'] }}">
                                <i class="grid__ratio"></i>
                                <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => \Illuminate\Support\Number::format($index + 1)]) }}" loading="lazy">
                            </a>
                            @if ($favorites !== null)
                                <button class="heart" type="button" data-heart="{{ $tile['id'] }}" aria-pressed="false" aria-label="{{ __('guests.gallery.mark', ['number' => \Illuminate\Support\Number::format($index + 1)]) }}" hidden>
                                    <svg class="heart__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
                                </button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </main>

        <footer class="gallery__footer">
            @if ($author['name'] === null)
                <p class="muted">{{ __('ftdsk.gallery.by', ['name' => $photographer]) }}</p>
            @else
                <p class="gallery__author">{{ $author['name'] }}</p>
            @endif

            @if ($author['website'] !== null || $author['instagram'] !== null)
                <p class="gallery__links">
                    @if ($author['website'] !== null)
                        <a class="link" href="{{ $author['website'] }}" rel="noreferrer nofollow">{{ $author['website_label'] }}</a>
                    @endif
                    @if ($author['instagram'] !== null)
                        <a class="link" href="{{ $author['instagram_url'] }}" rel="noreferrer nofollow">{{ __('ftdsk.gallery.instagram', ['name' => $author['instagram']]) }}</a>
                    @endif
                </p>
            @endif

            @if ($author['booking'] !== null)
                <a class="button" href="{{ $author['booking'] }}" rel="noreferrer nofollow">{{ __('ftdsk.gallery.book') }}</a>
            @endif

            <p class="gallery__signature muted small">{{ __('ftdsk.brand') }}</p>
            @include('gallery.partials.report-link')
            @include('gallery.partials.locale')
        </footer>

        <div class="slideshow" id="slideshow" role="dialog" aria-modal="true" tabindex="-1" aria-label="{{ __('ftdsk.gallery.slideshow.title') }}" hidden>
            <header class="bar slideshow__bar">
                <span class="slideshow__status">
                    <span id="slideshow-position"></span>
                    <span class="slideshow__section" id="slideshow-section" hidden></span>
                </span>
                <button class="link link--button" type="button" id="slideshow-close">{{ __('ftdsk.gallery.slideshow.close') }}</button>
            </header>
            <div class="slideshow__stage" id="slideshow-stage">
                <img class="slideshow__image" id="slideshow-img-a" alt="">
                <img class="slideshow__image" id="slideshow-img-b" alt="">
                <p class="slideshow__error" id="slideshow-error" role="status" hidden></p>
            </div>
            <nav class="bar slideshow__bar slideshow__controls" aria-label="{{ __('ftdsk.gallery.slideshow.controls') }}">
                <div class="slideshow__group">
                    <button class="link link--button" type="button" id="slideshow-prev">{{ __('ftdsk.gallery.previous') }}</button>
                    <button class="link link--button" type="button" id="slideshow-toggle" aria-pressed="false">{{ __('ftdsk.gallery.slideshow.pause') }}</button>
                    <button class="link link--button" type="button" id="slideshow-next">{{ __('ftdsk.gallery.next') }}</button>
                </div>
                <div class="slideshow__group">
                    <div class="slideshow__choices" role="group" aria-label="{{ __('ftdsk.gallery.slideshow.interval') }}">
                        @foreach ([5, 8, 10] as $seconds)
                            <button class="link link--button" type="button" data-slideshow-interval="{{ $seconds }}" aria-pressed="{{ $seconds === 5 ? 'true' : 'false' }}">{{ __('ftdsk.gallery.slideshow.seconds', ['seconds' => $seconds]) }}</button>
                        @endforeach
                    </div>
                    @if ($anchors !== [])
                        <div class="slideshow__choices" id="slideshow-scope" role="group" aria-label="{{ __('ftdsk.gallery.slideshow.scope') }}">
                            <button class="link link--button" type="button" data-slideshow-scope="all" aria-pressed="true">{{ __('ftdsk.gallery.slideshow.all') }}</button>
                            <button class="link link--button" type="button" data-slideshow-scope="section" aria-pressed="false">{{ __('ftdsk.gallery.slideshow.section') }}</button>
                        </div>
                    @endif
                </div>
            </nav>
        </div>

        @php
            $slideshowConfig = [
                'pause' => __('ftdsk.gallery.slideshow.pause'),
                'play' => __('ftdsk.gallery.slideshow.play'),
                'position' => __('ftdsk.gallery.position', ['number' => ':number', 'count' => ':count']),
                'error' => __('ftdsk.gallery.slideshow.error'),
            ];
        @endphp
        <script type="application/json" id="slideshow-config">@json($slideshowConfig)</script>
        <script src="{{ asset('js/slideshow.js') }}" defer></script>
        @if ($favorites !== null)
            @include('gallery.partials.favorites', ['page' => 'grid'])
        @endif
    @endif
@endsection
