@extends('layouts.app')

@section('title', $album->title)
@section('page-class', 'page--cover')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <a class="link" href="{{ route('app.albums.show', ['album' => $album->id]) }}">{{ __('ftdsk.access.back') }}</a>
    <p class="label">{{ __('ftdsk.albums.photos.title') }}</p>
    <h1 class="title">{{ $album->title }}</h1>

    @if (session('photos_deleted') !== null)
        <p role="status">{{ __('ftdsk.albums.photos.deleted', ['count' => session('photos_deleted')]) }}</p>
    @endif
    @foreach ($errors->all() as $message)
        <p class="error" role="alert">{{ $message }}</p>
    @endforeach

    @if ($tiles->isEmpty())
        <p class="muted">{{ __('ftdsk.albums.photos.empty') }}</p>
    @else
        <p class="muted">{{ __('ftdsk.albums.photos.lead') }}</p>
        <form class="stack" method="post" action="{{ route('app.albums.photos.delete', ['album' => $album->id]) }}">
            @csrf
            <ul class="grid grid--picker">
                @foreach ($tiles as $tile)
                    <li class="grid__item" style="{{ $tile['style'] }}">
                        <label class="pick">
                            <i class="grid__ratio"></i>
                            <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ $tile['name'] }}" loading="lazy">
                            <input type="checkbox" name="photos[]" value="{{ $tile['id'] }}">
                        </label>
                    </li>
                @endforeach
            </ul>
            <label><input type="checkbox" name="confirm" value="1" required> {{ __('ftdsk.albums.photos.confirm') }}</label>
            <button class="button" type="submit">{{ __('ftdsk.albums.photos.delete') }}</button>
        </form>
    @endif
@endsection
