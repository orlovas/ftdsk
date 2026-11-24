@extends('layouts.gallery')

@section('title', $album->title)

@section('content')
    @if ($cover === null)
        <main class="gallery__empty">
            <h1 class="title">{{ $album->title }}</h1>
            <p class="muted">{{ __('ftdsk.gallery.empty') }}</p>
        </main>
    @else
        <header class="cover" @if ($cover['color'] !== null) style="background-color: {{ $cover['color'] }}" @endif>
            <img class="cover__image" src="{{ $cover['view'] }}" width="{{ $cover['width'] }}" height="{{ $cover['height'] }}" alt="" fetchpriority="high">
        </header>

        <main class="gallery__main">
            <div class="gallery__head">
                <h1 class="title">{{ $album->title }}</h1>
                <p class="muted">{{ trans_choice('ftdsk.gallery.count', $tiles->count(), ['count' => $tiles->count()]) }}</p>
            </div>

            <ul class="grid">
                @foreach ($tiles as $tile)
                    <li class="grid__item" id="{{ $tile['id'] }}" style="--ratio: {{ $tile['ratio'] }}@if ($tile['color'] !== null); background-color: {{ $tile['color'] }}@endif">
                        <a class="grid__link" href="{{ $tile['url'] }}">
                            <i class="grid__ratio"></i>
                            <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => $loop->iteration]) }}" loading="lazy">
                        </a>
                    </li>
                @endforeach
            </ul>
        </main>

        <footer class="gallery__footer">
            <p class="muted">{{ __('ftdsk.gallery.by', ['name' => $photographer]) }}</p>
        </footer>
    @endif
@endsection
