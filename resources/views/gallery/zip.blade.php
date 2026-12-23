@extends('layouts.gallery')

@section('title', $album->title)

@if ($refresh !== null)
    @section('head')
        <meta http-equiv="refresh" content="{{ $refresh }}">
    @endsection
@endif

@section('content')
    <main class="page page--narrow page--zip">
        <a class="link" href="{{ $back }}">{{ __('ftdsk.gallery.back') }}</a>
        <div class="zip__head">
            <h1 class="title display-font">{{ $album->title }}</h1>
            @if ($parts !== [])
                <p class="muted">{{ trans_choice('ftdsk.gallery.count', $count, ['count' => \Illuminate\Support\Number::format($count)]) }}</p>
            @endif
        </div>

        @if ($parts === [])
            <p class="muted">{{ __('ftdsk.gallery.empty') }}</p>
        @else
            @if ($sizes !== [])
                <nav class="gallery__sizes" aria-label="{{ __('ftdsk.gallery.zip.size') }}">
                    @foreach ($sizes as $value => $url)
                        <a class="zip__size" href="{{ $url }}" rel="nofollow" @if ($variant->value === $value) aria-current="page" @endif>
                            <span class="zip__size-name">{{ __($value === 'web' ? 'ftdsk.gallery.save_web' : 'ftdsk.gallery.save') }}</span>
                            <span>{{ $weights[$value] }}</span>
                            <span class="muted small">{{ $value === 'web' ? __('ftdsk.gallery.zip.note_web', ['size' => config('ftdsk.processing.variants.web.size')]) : __('ftdsk.gallery.zip.note_original') }}</span>
                        </a>
                    @endforeach
                </nav>
            @endif

            <div class="zip__phone">
                <p class="muted">{{ __('ftdsk.gallery.zip.phone_hint') }}</p>
                <button class="link link--button" type="button" id="zip-copy" data-url="{{ $link }}" data-copied="{{ __('ftdsk.gallery.zip.copied') }}" hidden>{{ __('ftdsk.gallery.zip.copy') }}</button>
                <p class="zip__copied" id="zip-copied" role="status"></p>
            </div>

            @if ($refresh !== null)
                <div class="zip__waiting">
                    @include('partials.art.zip')
                    <p role="status">{{ __('ftdsk.gallery.zip.waiting') }}</p>
                </div>
            @endif

            @php($lead = collect($parts)->search(fn (array $part) => $part['url'] !== null))
            <ul class="rows zip__parts" id="zip-parts" data-download="{{ __('ftdsk.gallery.zip.download') }}" data-again="{{ __('ftdsk.gallery.zip.again') }}">
                @foreach ($parts as $index => $part)
                    <li class="rows__item" @if ($part['id'] !== null) data-part="{{ $part['id'] }}" @endif>
                        <span class="rows__main">
                            <strong id="zip-part-{{ $loop->iteration }}">{{ count($parts) === 1 ? __('ftdsk.gallery.zip.single') : __('ftdsk.gallery.zip.part', ['number' => \Illuminate\Support\Number::format($loop->iteration), 'count' => \Illuminate\Support\Number::format($loop->count)]) }}</strong>
                            <span class="muted small">{{ trans_choice('ftdsk.gallery.count', $part['files'], ['count' => \Illuminate\Support\Number::format($part['files'])]) }}, {{ $part['size'] }}</span>
                            <span class="muted small" data-started hidden>{{ __('ftdsk.gallery.zip.started') }}</span>
                        </span>
                        @if ($part['url'] === null)
                            <span class="muted">{{ __('ftdsk.gallery.saving') }}</span>
                        @else
                            <a class="{{ $index === $lead ? 'button' : 'link' }}" href="{{ $part['url'] }}" rel="nofollow" aria-describedby="zip-part-{{ $loop->iteration }}">{{ __('ftdsk.gallery.zip.download') }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($parts !== [])
            <script src="{{ asset('js/zip.js') }}" defer></script>
        @endif

        <footer class="zip__footer">
            @include('gallery.partials.locale')
        </footer>
    </main>
@endsection
