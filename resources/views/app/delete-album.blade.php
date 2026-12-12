@extends('layouts.app')

@section('title', $album->title)

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <a class="link" href="{{ route('app.albums.show', ['album' => $album->id]) }}">{{ __('ftdsk.access.back') }}</a>
    <p class="label">{{ __('ftdsk.albums.trash.delete_album') }}</p>
    <h1 class="title">{{ $album->title }}</h1>
    <p>{{ __('ftdsk.albums.trash.delete_lead', ['days' => $days]) }}</p>

    <form class="stack" method="post" action="{{ route('app.albums.delete.store', ['album' => $album->id]) }}">
        @csrf
        <label><input type="checkbox" name="confirm" value="1" required> {{ __('ftdsk.albums.trash.confirm') }}</label>
        @error('confirm')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror
        <button class="button" type="submit">{{ __('ftdsk.albums.trash.delete_album') }}</button>
    </form>
@endsection
