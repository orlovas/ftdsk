@extends('layouts.gallery')

@section('title', $album->title)
{{-- viewport-fit: be jo env(safe-area-inset-bottom) visada 0 ir apatinė juosta atsidurtų po telefono brūkšniu. --}}
@section('viewport', 'width=device-width, initial-scale=1, viewport-fit=cover')

@section('head')
    @include('gallery.partials.link-preview')
@endsection

@section('content')
    @if ($cover === null)
        @php
            $emptyNeedsEmail = $favorites !== null && is_string(session('guest_email_required'));
        @endphp
        <main class="gallery__empty">
            <h1 class="title">{{ $album->title }}</h1>
            <p class="muted">{{ __('ftdsk.gallery.empty') }}</p>
            @if ($emptyNeedsEmail)
                @include('gallery.partials.favorites-bar')
            @endif
        </main>
        <footer class="gallery__footer">
            @include('gallery.partials.bottom', ['report' => true])
        </footer>
        @if ($emptyNeedsEmail)
            @include('gallery.partials.favorites', ['page' => 'empty'])
        @endif
    @else
        @php
            $count = trans_choice('ftdsk.gallery.count', $tiles->count(), ['count' => \Illuminate\Support\Number::format($tiles->count())]);
            // Be $framing (šablonas atvaizduotas ne per GalleryController) telefonas rodo tą patį viršelį be kadro.
            $phone = $framing['phone'] ?? $cover;
            $view = $framing['phoneFrame']['mode'] ?? \App\Support\CoverFrame::defaultPhoneMode((int) $phone['width'], (int) $phone['height']);
            $style = ($cover['color'] === null ? '' : 'background-color: '.$cover['color'])
                .\App\Support\CoverFrame::css($framing['desktopFrame'] ?? null, 'cover')
                .\App\Support\CoverFrame::css($framing['phoneFrame'] ?? null, 'cover-phone');
        @endphp
        {{-- Telefone stačiai viršelis užima pirmą ekraną: aukšta nuotrauka jį užpildo, kitos telpa visos ant juodo. Kitur užrašo nėra. --}}
        <header class="cover cover--{{ $view }}" data-cover-id="{{ $cover['id'] }}" @if ($style !== '') style="{{ ltrim($style, '; ') }}" @endif>
            {{-- Kita nuotrauka telefonui – per <picture>, kad telefonas nesiųstų abiejų. Sąlyga – kaip ftdsk.css. --}}
            @if ($phone['id'] !== $cover['id'])
            <picture>
                <source media="screen and (max-width: 743.98px) and (orientation: portrait)" srcset="{{ $phone['view'] }}" width="{{ $phone['width'] }}" height="{{ $phone['height'] }}">
            @endif
            <img class="cover__image" src="{{ $cover['view'] }}" width="{{ $cover['width'] }}" height="{{ $cover['height'] }}" alt="" fetchpriority="high">
            @if ($phone['id'] !== $cover['id'])
            </picture>
            @endif
            <div class="cover__text">
                {{-- Skaitytuvui pavadinimas yra žemiau, antraštėje (h1). --}}
                <div aria-hidden="true">
                    <p class="cover__title display-font">{{ $album->title }}</p>
                    <p class="cover__facts">{{ $album->shot_on === null ? '' : $album->shot_on->format('Y-m-d').' · ' }}{{ $count }}</p>
                </div>
                @if ($view === 'whole')
                    <a class="link cover__down" href="#photos">{{ __('ftdsk.gallery.to_photos') }}</a>
                @endif
            </div>
        </header>

        <main class="gallery__main" id="photos">
            <div class="gallery__head">
                <div class="gallery__name">
                    <h1 class="gallery__title display-font">{{ $album->title }}</h1>
                    <p class="gallery__facts muted">
                        @if ($album->shot_on !== null)
                            <time datetime="{{ $album->shot_on->format('Y-m-d') }}">{{ $album->shot_on->format('Y-m-d') }}</time> ·
                        @endif
                        {{ $count }}
                    </p>
                    @if ($favorites !== null)
                        <div class="gallery__guest">
                            <button class="link link--button favorites__email" type="button" id="favorites-email" hidden></button>
                        </div>
                    @endif
                </div>
                <div class="gallery__actions">
                    {{-- Tvarka kaip telefone: pagrindinis veiksmas pirmas; kompiuteryje jis dešinėje (row-reverse). --}}
                    <div class="gallery__buttons">
                        @if ($zip !== null)
                            <a class="button gallery__download" href="{{ $zip }}" rel="nofollow"@if ($pin['needs']['zip'] ?? false) data-needs-pin @endif>{{ __('ftdsk.gallery.zip.download') }}</a>
                        @endif
                        <button class="button button--outline" type="button" data-slideshow-open hidden>{{ __('ftdsk.gallery.slideshow.start') }}</button>
                        <button class="button button--outline" type="button" id="gallery-share" data-url="{{ App\Support\GalleryLinks::route('gallery.show', ['photographer' => $photographer, 'gallery' => $album->slug]) }}" data-title="{{ $album->title }}" data-copied="{{ __('ftdsk.gallery.zip.copied') }}" hidden>{{ __('ftdsk.gallery.share.start') }}</button>
                    </div>
                    <p class="gallery__shared muted small" id="gallery-shared" role="status"></p>
                </div>
            </div>

            @if ($anchors !== [])
                <nav class="gallery__sections" aria-label="{{ __('ftdsk.gallery.sections') }}">
                    @foreach ($anchors as $name => $anchor)
                        <a class="link" href="#{{ $anchor }}">{{ $name }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($favorites !== null)
                @include('gallery.partials.favorites-panel')
                <div class="favorites__list" id="favorites-list" hidden>
                    <p class="favorites__instruction prewrap" id="favorites-instruction" hidden></p>
                </div>
                <p class="favorites__hint muted" id="favorites-hint" hidden>{{ __('guests.gallery.hint') }}</p>
                <div class="favorites__empty" id="favorites-filter-empty" hidden>
                    <p class="muted" role="status">{{ __('guests.gallery.filter_empty') }}</p>
                    <button class="link link--button" type="button" id="favorites-filter-reset">{{ __('guests.gallery.filter_show_all') }}</button>
                </div>
            @endif

            {{-- Numeracija eina per visus skyrius: raktas – vieta bendrame sąraše, kaip nuotraukos puslapyje. --}}
            @foreach ($tiles->groupBy('section', preserveKeys: true) as $name => $inSection)
                @if ((string) $name !== '')
                    <div @class(['gallery__section-head', 'gallery__section-head--first' => $loop->first])>
                        <h2 class="gallery__section display-font" id="{{ $anchors[$name] }}">{{ $name }}</h2>
                        <div class="gallery__section-actions">
                            @if ($zip !== null)
                                <button class="link link--button gallery__section-play" type="button" data-selection-open data-selection-scope="section" data-selection-section="{{ $name }}" hidden>{{ __('ftdsk.gallery.download_menu') }}</button>
                            @endif
                            <button class="link link--button gallery__section-play" type="button" data-slideshow-open data-slideshow-section="{{ $name }}" hidden>{{ __('ftdsk.gallery.slideshow.start') }}</button>
                        </div>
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
                                @include('gallery.partials.heart', ['photoId' => $tile['id'], 'photoNumber' => $index + 1])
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

            @include('gallery.partials.bottom', ['report' => true])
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
                    <button class="link link--button" type="button" id="slideshow-toggle">{{ __('ftdsk.gallery.slideshow.pause') }}</button>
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
        <script src="{{ asset('js/gallery-share.js') }}" defer></script>
        @if ($favorites !== null)
            @include('gallery.partials.favorites', ['page' => 'grid'])
        @endif
        @isset($pin)
            @include('gallery.partials.pin-dialog', ['photoNumber' => null])
        @endisset
        @if ($zip !== null)
            @include('gallery.partials.selection-dialog')
        @endif
    @endif
@endsection
