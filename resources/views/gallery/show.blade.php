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
        <header class="cover" @if ($cover['color'] !== null) style="background-color: {{ $cover['color'] }}" @endif>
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
                    @if ($zip !== null)
                        <a class="link" href="{{ $zip }}" rel="nofollow">{{ __('ftdsk.gallery.zip.download') }}</a>
                    @endif
                </div>
            </div>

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
                    <h2 class="gallery__section title" id="{{ $anchors[$name] }}">{{ $name }}</h2>
                @endif
                <ul class="grid">
                    @foreach ($inSection as $index => $tile)
                        <li class="grid__item" id="{{ $tile['id'] }}" style="{{ $tile['style'] }}">
                            <a class="grid__link" href="{{ $tile['url'] }}">
                                <i class="grid__ratio"></i>
                                <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => \Illuminate\Support\Number::format($index + 1)]) }}" loading="lazy">
                            </a>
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
    @endif
@endsection
