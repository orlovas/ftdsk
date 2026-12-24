@extends('layouts.gallery')

@section('title', $album->title)

@section('head')
    @include('gallery.partials.link-preview')
@endsection

@section('content')
    {{-- Iki slaptažodžio puslapyje – tik pavadinimas ir laukelis; vienintelis peržiūros adresas – sulietas og:image (LinkPreview, išimtis iš D-140). --}}
    <main>
        <form class="page page--narrow" method="post" action="{{ App\Support\GalleryLinks::route('gallery.unlock', ['photographer' => $photographer, 'gallery' => $album->slug]) }}">
            @csrf
            <h1 class="title">{{ $album->title }}</h1>
            <p class="muted">{{ __('ftdsk.gallery.locked.lead') }}</p>
            <label class="label" for="gallery-password">{{ __('ftdsk.gallery.locked.label') }}</label>
            <div class="split">
                <input class="field" id="gallery-password" name="password" type="password" required autocomplete="current-password" autofocus>
                <button class="button" type="submit">{{ __('ftdsk.gallery.locked.submit') }}</button>
            </div>
            @error('password')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
        </form>
    </main>
    <footer class="gallery__footer">
        @include('gallery.partials.bottom', ['report' => true])
    </footer>
@endsection
