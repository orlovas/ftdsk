@extends('layouts.app')

@section('title', $album->title)

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <a class="link" href="{{ route('app.albums.show', ['album' => $album->id]) }}">{{ __('ftdsk.access.back') }}</a>
    <p class="label">{{ __('ftdsk.albums.order.title') }}</p>
    <h1 class="title">{{ $album->title }}</h1>

    @if (session('order_saved'))
        <p role="status">{{ __('ftdsk.albums.order.saved') }}</p>
    @endif
    @error('mode')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror

    <p class="muted">{{ __('ftdsk.albums.order.lead') }}</p>

    <form method="post" action="{{ route('app.albums.order.update', ['album' => $album->id]) }}">
        @csrf
        @foreach ($modes as $mode)
            <button class="link link--button" type="submit" name="mode" value="{{ $mode }}" aria-pressed="{{ $album->sort_mode === $mode ? 'true' : 'false' }}">{{ __('ftdsk.albums.order.mode.'.$mode) }}</button>
        @endforeach
    </form>
@endsection
