@extends('layouts.app')

@section('title', $album->title)
@section('page-class', 'page--cover')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <a class="link" href="{{ route('app.albums.show', ['album' => $album->id]) }}">{{ __('ftdsk.access.back') }}</a>
    <p class="label">{{ __('ftdsk.albums.trash.title') }}</p>
    <h1 class="title">{{ $album->title }}</h1>

    @if (session('photos_restored') !== null)
        <p role="status">{{ __('ftdsk.albums.trash.photos_restored', ['count' => session('photos_restored')]) }}</p>
    @endif
    @foreach ($errors->all() as $message)
        <p class="error" role="alert">{{ $message }}</p>
    @endforeach

    @if ($tiles->isEmpty())
        <p class="muted">{{ __('ftdsk.albums.trash.empty') }}</p>
    @else
        <form class="stack" method="post" action="{{ route('app.albums.trash.restore', ['album' => $album->id]) }}">
            @csrf
            <ul class="grid grid--picker">
                @foreach ($tiles as $tile)
                    <li class="grid__item">
                        <label class="pick">
                            @if ($tile['thumb'] !== null)
                                <img class="grid__image" src="{{ $tile['thumb'] }}" alt="{{ $tile['name'] }}" loading="lazy">
                            @endif
                            <span class="small">{{ $tile['name'] }}</span>
                            <span class="muted small">{{ __('ftdsk.albums.trash.until', ['date' => $tile['until']]) }}</span>
                            <input type="checkbox" name="photos[]" value="{{ $tile['id'] }}">
                        </label>
                    </li>
                @endforeach
            </ul>
            <button class="button" type="submit">{{ __('ftdsk.albums.trash.restore_selected') }}</button>
        </form>
    @endif
@endsection
