@extends('layouts.gallery')

@section('title', $album->title)

@section('content')
    <main>
        <form class="page page--narrow" method="post" action="{{ $action }}">
            @csrf
            <h1 class="title">{{ $album->title }}</h1>
            <p class="muted">{{ __('ftdsk.gallery.pin.lead') }}</p>
            <label class="label" for="gallery-pin">{{ __('ftdsk.gallery.pin.label') }}</label>
            <div class="split">
                <input class="field" id="gallery-pin" name="pin" type="text" inputmode="numeric" required autocomplete="off" autofocus>
                <button class="button" type="submit">{{ __('ftdsk.gallery.pin.submit') }}</button>
            </div>
            @error('pin')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            @if ($web !== null)
                <a class="link" href="{{ $web }}" rel="nofollow">{{ __('ftdsk.gallery.pin.web') }}</a>
            @endif
            <a class="link" href="{{ $back }}">{{ __('ftdsk.gallery.back') }}</a>
        </form>
    </main>
    <footer class="gallery__footer">
        @include('gallery.partials.bottom', ['report' => false])
    </footer>
@endsection
