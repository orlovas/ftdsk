@extends('layouts.gallery')

@section('title', $album->title)

@if ($refresh !== null)
    @section('head')
        <meta http-equiv="refresh" content="{{ $refresh }}">
    @endsection
@endif

@section('content')
    <main class="page page--narrow">
        <h1 class="title">{{ $album->title }}</h1>

        @if ($parts === [])
            <p class="muted">{{ __('ftdsk.gallery.empty') }}</p>
        @else
            @if ($sizes !== [])
                <nav class="gallery__sizes" aria-label="{{ __('ftdsk.gallery.zip.size') }}">
                    @foreach ($sizes as $value => $url)
                        <a class="link" href="{{ $url }}" rel="nofollow" @if ($variant->value === $value) aria-current="page" @endif>{{ __($value === 'web' ? 'ftdsk.gallery.save_web' : 'ftdsk.gallery.save') }}</a>
                    @endforeach
                </nav>
            @endif

            @php($lead = count($parts) === 1 ? 'ftdsk.gallery.zip.lead' : 'ftdsk.gallery.zip.several')
            <p class="muted">{{ __($variant->value === 'web' ? $lead.'_web' : $lead) }}</p>

            @if ($refresh !== null)
                <p role="status">{{ __('ftdsk.gallery.zip.waiting') }}</p>
            @endif

            <ul class="rows">
                @foreach ($parts as $part)
                    <li class="rows__item">
                        <span class="rows__main">
                            <strong>{{ count($parts) === 1 ? __('ftdsk.gallery.zip.single') : __('ftdsk.gallery.zip.part', ['number' => \Illuminate\Support\Number::format($loop->iteration), 'count' => \Illuminate\Support\Number::format($loop->count)]) }}</strong>
                            <span class="muted small">{{ trans_choice('ftdsk.gallery.count', $part['files'], ['count' => \Illuminate\Support\Number::format($part['files'])]) }}, {{ $part['size'] }}</span>
                        </span>
                        @if ($part['url'] === null)
                            <span class="muted">{{ __('ftdsk.gallery.saving') }}</span>
                        @else
                            <a class="link" href="{{ $part['url'] }}" rel="nofollow">{{ __('ftdsk.gallery.zip.download') }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <a class="link" href="{{ $back }}">{{ __('ftdsk.gallery.back') }}</a>
    </main>
    <footer class="gallery__footer">
        @include('gallery.partials.locale')
    </footer>
@endsection
