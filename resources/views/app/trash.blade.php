@extends('layouts.app')

@section('title', __('ftdsk.albums.trash.title'))

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <h1 class="title">{{ __('ftdsk.albums.trash.title') }}</h1>

    @if (session('album_trashed') !== null)
        <p role="status">{{ __('ftdsk.albums.trash.album_trashed', ['title' => session('album_trashed')]) }}</p>
    @endif
    @if (session('trash_restored') !== null)
        <p role="status">{{ __('ftdsk.albums.trash.album_restored', ['title' => session('trash_restored')]) }}</p>
    @endif
    @foreach ($errors->all() as $message)
        <p class="error" role="alert">{{ $message }}</p>
    @endforeach

    @if ($albums->isEmpty() && $withPhotos->isEmpty() && $withRaw->isEmpty())
        <p class="muted">{{ __('ftdsk.albums.trash.empty') }}</p>
    @endif

    @foreach ($albums as $album)
        <form class="split split--center" method="post" action="{{ route('app.trash.albums.restore', ['album' => $album['id']]) }}">
            @csrf
            <p>{{ $album['title'] }} <span class="muted small">{{ __('ftdsk.albums.trash.until', ['date' => $album['until']]) }}</span></p>
            <button class="button" type="submit">{{ __('ftdsk.albums.trash.restore') }}</button>
        </form>
    @endforeach

    @foreach ($withPhotos as $album)
        <p><a class="link" href="{{ route('app.albums.trash', ['album' => $album->id]) }}">{{ __('ftdsk.albums.trash.in_album', ['title' => $album->title, 'count' => $album->trashed_count]) }}</a></p>
    @endforeach

    @foreach ($withRaw as $album)
        <p><a class="link" href="{{ route('app.albums.raw', ['album' => $album->id]) }}">{{ __('ftdsk.raw.in_album', ['title' => $album->title, 'count' => $album->trashed_count]) }}</a></p>
    @endforeach
@endsection
