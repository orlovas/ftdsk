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

    @error('photos')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror

    @foreach (['section', 'direction'] as $field)
        @error($field)
            <p class="error" role="alert">{{ $message }}</p>
        @enderror
    @endforeach

    @if (count($sections) > 1)
        <h2 class="label">{{ __('ftdsk.albums.order.sections') }}</h2>
        <ul class="rows">
            @foreach ($sections as $name)
                <li class="rows__item">
                    <span>{{ $name }}</span>
                    <form method="post" action="{{ route('app.albums.order.sections', ['album' => $album->id]) }}">
                        @csrf
                        <input type="hidden" name="section" value="{{ $name }}">
                        <button class="link link--button" type="submit" name="direction" value="up" @disabled($loop->first)>{{ __('ftdsk.albums.order.up') }}</button>
                        <button class="link link--button" type="submit" name="direction" value="down" @disabled($loop->last)>{{ __('ftdsk.albums.order.down') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($tiles->isNotEmpty())
        <h2 class="label">{{ __('ftdsk.albums.order.photos') }}</h2>
        <p class="muted">{{ __('ftdsk.albums.order.photos_lead') }}</p>

        <form method="post" action="{{ route('app.albums.order.photos', ['album' => $album->id]) }}">
            @csrf
            <button class="link link--button" type="submit" name="to" value="start">{{ __('ftdsk.albums.order.to_start') }}</button>
            <button class="link link--button" type="submit" name="to" value="end">{{ __('ftdsk.albums.order.to_end') }}</button>

            @foreach ($tiles->groupBy('section', preserveKeys: true) as $name => $inSection)
                @if ((string) $name !== '')
                    <h3 class="label">{{ $name }}</h3>
                @endif
                <ul class="grid grid--picker">
                    @foreach ($inSection as $index => $tile)
                        <li class="grid__item" style="{{ $tile['style'] }}">
                            <label class="pick">
                                <input type="checkbox" name="photos[]" value="{{ $tile['id'] }}">
                                <i class="grid__ratio"></i>
                                <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => $index + 1]) }}" loading="lazy">
                            </label>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </form>
    @endif
@endsection
