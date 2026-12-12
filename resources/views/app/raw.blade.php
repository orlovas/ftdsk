@extends('layouts.app')

@section('title', $album->title)
@section('page-class', 'page--cover')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <a class="link" href="{{ route('app.albums.show', ['album' => $album->id]) }}">{{ __('ftdsk.access.back') }}</a>
    <p class="label">{{ __('ftdsk.raw.title') }}</p>
    <h1 class="title">{{ $album->title }}</h1>
    <p class="muted">{{ __('ftdsk.raw.lead') }}</p>
    @if ($usage !== null)
        <p class="muted">{{ $usage }}</p>
    @endif
    @if ($eraseAfter !== null)
        <p class="error">{{ __('ftdsk.raw.erase_after', ['date' => $eraseAfter]) }}</p>
    @endif

    @if (session('raw_deleted') !== null)
        <p role="status">{{ __('ftdsk.raw.deleted', ['count' => session('raw_deleted'), 'days' => (int) config('ftdsk.trash.days')]) }}</p>
    @endif
    @if (session('raw_restored') !== null)
        <p role="status">{{ __('ftdsk.raw.restored', ['count' => session('raw_restored')]) }}</p>
    @endif
    @foreach ($errors->all() as $message)
        <p class="error" role="alert">{{ $message }}</p>
    @endforeach

    @if (session('raw_guests_saved'))
        <p role="status">{{ __('ftdsk.raw.guests.saved') }}</p>
    @endif
    @if ($download !== null)
        @include('partials.raw-download')
    @endif
    @if ($guests !== null)
        <form class="stack" method="post" action="{{ route('app.albums.raw.guests', ['album' => $album->id]) }}">
            @csrf
            <label><input type="checkbox" name="raw_for_guests" value="1" @checked($guests['allowed'])> {{ __('ftdsk.raw.guests.label') }}</label>
            <p class="muted small">{{ __('ftdsk.raw.guests.hint') }}</p>
            <button class="link link--button" type="submit">{{ __('ftdsk.raw.guests.save') }}</button>
        </form>
        @if ($guests['url'] !== null)
            <p class="muted small">{{ __('ftdsk.raw.guests.link') }}: <a class="link" href="{{ $guests['url'] }}">{{ $guests['url'] }}</a></p>
        @endif
    @endif

    @if ($upload !== null)
        @include('app._raw-upload')
    @endif

    @if ($refused->isNotEmpty())
        <h2 class="label">{{ __('ftdsk.raw.refused') }}</h2>
        <ul class="rows">
            @foreach ($refused as $name)
                <li class="rows__item"><span class="rows__main error">{{ $name }}</span></li>
            @endforeach
        </ul>
    @endif

    @if ($files->isEmpty())
        <p class="muted">{{ __('ftdsk.raw.empty') }}</p>
    @else
        <form class="stack" method="post" action="{{ route('app.albums.raw.delete', ['album' => $album->id]) }}">
            @csrf
            <ul class="rows stack__field">
                @foreach ($files as $file)
                    <li class="rows__item">
                        @if ($file['ready'])
                            <label class="rows__main"><span><input type="checkbox" name="raw[]" value="{{ $file['id'] }}" @checked(in_array($file['id'], (array) old('raw'), true))> {{ $file['name'] }}</span></label>
                        @else
                            <span class="rows__main">{{ $file['name'] }}</span>
                        @endif
                        <span class="muted small">{{ $file['size'] }} · {{ $file['status'] }}</span>
                    </li>
                @endforeach
            </ul>
            <label><input type="checkbox" name="confirm" value="1" required> {{ __('ftdsk.raw.confirm') }}</label>
            <button class="button" type="submit">{{ __('ftdsk.raw.delete_selected') }}</button>
        </form>
    @endif

    @if ($trash->isNotEmpty())
        <h2 class="label">{{ __('ftdsk.albums.trash.title') }}</h2>
        <form class="stack" method="post" action="{{ route('app.albums.raw.restore', ['album' => $album->id]) }}">
            @csrf
            <ul class="rows stack__field">
                @foreach ($trash as $file)
                    <li class="rows__item">
                        <label class="rows__main"><span><input type="checkbox" name="raw[]" value="{{ $file['id'] }}"> {{ $file['name'] }}</span></label>
                        <span class="muted small">{{ $file['size'] }} · {{ __('ftdsk.albums.trash.until', ['date' => $file['until']]) }}</span>
                    </li>
                @endforeach
            </ul>
            <button class="button" type="submit">{{ __('ftdsk.albums.trash.restore_selected') }}</button>
        </form>
    @endif
@endsection
