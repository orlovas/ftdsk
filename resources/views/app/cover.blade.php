@extends('layouts.app')

@section('title', $album->title)
@section('page-class', 'page--cover')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <a class="link" href="{{ route('app.albums.show', ['album' => $album->id]) }}">{{ __('ftdsk.access.back') }}</a>
    <p class="label">{{ __('ftdsk.cover.title') }}</p>
    <h1 class="title">{{ $album->title }}</h1>

    @if (session('cover_saved'))
        <p role="status">{{ __('ftdsk.cover.saved') }}</p>
    @endif
    @error('photo')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror

    @if ($cover === null)
        {{-- Rodyti nėra ko, todėl ir „grąžinti pirmąją“ čia nėra: paspaudus išsaugotas pasirinkimas tik dingtų. --}}
        <p class="muted">{{ __($album->cover_photo_id === null ? 'ftdsk.cover.empty' : 'ftdsk.cover.empty_chosen') }}</p>
    @else
        <img class="cover-current" src="{{ $cover['thumb'] }}" width="{{ $cover['width'] }}" height="{{ $cover['height'] }}" alt="">
        <p>{{ __('ftdsk.cover.state.'.$state) }}</p>

        @if ($album->cover_photo_id !== null)
            <form method="post" action="{{ route('app.albums.cover.update', ['album' => $album->id]) }}">
                @csrf
                <input type="hidden" name="photo" value="">
                <button class="link link--button" type="submit">{{ __('ftdsk.cover.reset') }}</button>
            </form>
        @endif

        <p class="muted">{{ __('ftdsk.cover.lead') }}</p>

        {{-- Be JS: kiekviena miniatiūra – formos mygtukas, vienas paspaudimas išsaugo. --}}
        <form method="post" action="{{ route('app.albums.cover.update', ['album' => $album->id]) }}">
            @csrf
            <ul class="grid grid--picker">
                @foreach ($tiles as $tile)
                    <li class="grid__item" style="{{ $tile['style'] }}">
                        <button class="pick" type="submit" name="photo" value="{{ $tile['id'] }}" aria-pressed="{{ $tile['id'] === $cover['id'] ? 'true' : 'false' }}">
                            <i class="grid__ratio"></i>
                            <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => $loop->iteration]) }}" loading="lazy">
                            @if ($tile['id'] === $cover['id'])
                                <span class="pick__mark">{{ __('ftdsk.cover.mark') }}</span>
                            @endif
                        </button>
                    </li>
                @endforeach
            </ul>
        </form>
    @endif
@endsection
