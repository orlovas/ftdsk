@extends('layouts.album-form')

@section('form-class', 'form__main--wide')

@section('form')
    <section class="form__section" aria-labelledby="form-heading">
        <h2 class="form__heading" id="form-heading">{{ __('ftdsk.albums.nav.trash') }}</h2>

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
                <ul class="grid grid--picker form__tiles">
                    @foreach ($tiles as $tile)
                        <li class="grid__item" style="{{ $tile['style'] }}">
                            <label class="album__tile">
                                <span class="pick album__frame">
                                    <i class="grid__ratio"></i>
                                    @if ($tile['thumb'] !== null)
                                        <img class="grid__image" src="{{ $tile['thumb'] }}" alt="" loading="lazy">
                                    @endif
                                    <input type="checkbox" name="photos[]" value="{{ $tile['id'] }}">
                                </span>
                                <span class="form__file" title="{{ $tile['name'] }}">{{ basename($tile['name']) }}</span>
                                @if (str_contains($tile['name'], '/'))
                                    <span class="form__file" title="{{ $tile['name'] }}">{{ dirname($tile['name']) }}</span>
                                @endif
                                <span class="form__file form__until">{{ __('ftdsk.albums.trash.until_short', ['date' => $tile['until']]) }}</span>
                            </label>
                        </li>
                    @endforeach
                </ul>
                <button class="button" type="submit">{{ __('ftdsk.albums.trash.restore_selected') }}</button>
            </form>
        @endif
    </section>
@endsection
