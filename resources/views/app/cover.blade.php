@extends('layouts.album-form')

@section('form-class', 'form__main--wide')

@section('form')
    <section class="form__section" aria-labelledby="form-heading">
        <h2 class="form__heading" id="form-heading">{{ __('ftdsk.cover.title') }}</h2>

        @if (session('cover_saved'))
            <p role="status">{{ __('ftdsk.cover.saved') }}</p>
        @endif
        {{-- Visų laukų klaida viena (ftdsk.cover.invalid). --}}
        @if ($errors->any())
            <p class="error" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($cover === null)
            {{-- Rodyti nėra ko, todėl ir „grąžinti pirmąją“ čia nėra: paspaudus išsaugotas pasirinkimas tik dingtų. --}}
            <p class="muted">{{ __($album->cover_photo_id === null ? 'ftdsk.cover.empty' : 'ftdsk.cover.empty_chosen') }}</p>
        @else
            <p>{{ __('ftdsk.cover.state.'.$state) }}</p>

            @if ($album->cover_photo_id !== null)
                <form method="post" action="{{ route('app.albums.cover.update', ['album' => $album->id]) }}">
                    @csrf
                    <input type="hidden" name="photo" value="">
                    <button class="link link--button" type="submit">{{ __('ftdsk.cover.reset') }}</button>
                </form>
            @endif

            @include('app._cover-editor')

            {{-- Redaktoriui veikiant (cover.js) šią dalį jis paslepia. --}}
            <div class="stack" data-cover-picker>
            <img class="cover-current" src="{{ $cover['thumb'] }}" width="{{ $cover['width'] }}" height="{{ $cover['height'] }}" alt="">
            <p class="muted">{{ __('ftdsk.cover.lead') }}</p>

            {{-- Be JS: kiekviena miniatiūra – formos mygtukas, vienas paspaudimas išsaugo. --}}
            <form method="post" action="{{ route('app.albums.cover.update', ['album' => $album->id]) }}">
                @csrf
                <ul class="grid grid--picker">
                    @foreach ($tiles as $tile)
                        <li class="grid__item" style="{{ $tile['style'] }}">
                            <button class="pick" type="submit" name="photo" value="{{ $tile['id'] }}" aria-pressed="{{ $tile['id'] === $cover['id'] ? 'true' : 'false' }}">
                                <i class="grid__ratio"></i>
                                <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => $loop->iteration]) }}" loading="lazy">
                                @if ($tile['id'] === $cover['id'])
                                    <span class="pick__mark">{{ __('ftdsk.cover.mark') }}</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            </form>
            </div>
        @endif
    </section>
@endsection
