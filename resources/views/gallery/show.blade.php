@extends('layouts.gallery')

@section('title', $album->title)

@section('content')
    @if ($cover === null)
        <main class="gallery__empty">
            <h1 class="title">{{ $album->title }}</h1>
            <p class="muted">{{ __('ftdsk.gallery.empty') }}</p>
        </main>
    @else
        <header class="cover" style="background-color: {{ $cover['color'] }}">
            <img class="cover__image" src="{{ $cover['view'] }}" width="{{ $cover['width'] }}" height="{{ $cover['height'] }}" alt="" fetchpriority="high">
        </header>

        <main class="gallery__main">
            <div class="gallery__head">
                <h1 class="title">{{ $album->title }}</h1>
                <p class="muted">{{ trans_choice('ftdsk.gallery.count', $tiles->count(), ['count' => $tiles->count()]) }}</p>
            </div>

            <ul class="grid">
                @foreach ($tiles as $tile)
                    @php($basis = $tile['width'] * 240 / $tile['height'])
                    <li class="grid__item" style="width: {{ round($basis) }}px; flex-grow: {{ round($basis) }}; background-color: {{ $tile['color'] }}">
                        <i class="grid__ratio" style="padding-bottom: {{ round($tile['height'] / $tile['width'] * 100, 4) }}%"></i>
                        <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => $loop->iteration]) }}" loading="lazy">
                    </li>
                @endforeach
            </ul>
        </main>

        <footer class="gallery__footer">
            <p class="muted">{{ __('ftdsk.gallery.by', ['name' => $photographer]) }}</p>
        </footer>
    @endif
@endsection
