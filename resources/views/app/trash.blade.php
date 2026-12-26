@extends('layouts.account-form')

@section('title', __('ftdsk.albums.trash.title'))
@section('lead', __('ftdsk.albums.trash.lead', ['days' => (int) config('ftdsk.trash.days')]))

@section('form')
    <div class="form__notes">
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
    </div>

    @if ($albums->isNotEmpty())
        <section class="form__group" aria-labelledby="trash-albums">
            <h2 class="form__label" id="trash-albums">{{ __('ftdsk.albums.trash.albums') }}</h2>
            <ul class="rows form__content">
                @foreach ($albums as $album)
                    <li class="rows__item">
                        <div class="rows__main form__fact">
                            <span>{{ $album['title'] }}</span>
                            <span class="muted small">{{ __('ftdsk.albums.trash.until', ['date' => $album['until']]) }}</span>
                        </div>
                        <form method="post" action="{{ route('app.trash.albums.restore', ['album' => $album['id']]) }}">
                            @csrf
                            <button class="link link--button" type="submit" aria-label="{{ __('ftdsk.albums.trash.restore') }}: {{ $album['title'] }}">{{ __('ftdsk.albums.trash.restore') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @foreach ([
        ['app.albums.trash', $withPhotos, __('ftdsk.albums.photos.title'), 'ftdsk.albums.trash.in_album'],
        ['app.albums.raw', $withRaw, __('ftdsk.raw.title'), 'ftdsk.raw.in_album'],
    ] as [$route, $inside, $heading, $counted])
        @if ($inside->isNotEmpty())
            <section class="form__group" aria-labelledby="trash-{{ $loop->iteration }}">
                <h2 class="form__label" id="trash-{{ $loop->iteration }}">{{ $heading }}</h2>
                <ul class="rows form__content">
                    @foreach ($inside as $album)
                        <li class="rows__item">
                            <div class="rows__main form__fact">
                                <span>{{ $album->title }}</span>
                                <span class="muted small">{{ __($counted, ['count' => $album->trashed_count]) }}</span>
                            </div>
                            <a class="link" href="{{ route($route, ['album' => $album->id]) }}" aria-label="{{ __('ftdsk.albums.trash.open') }}: {{ $album->title }}">{{ __('ftdsk.albums.trash.open') }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
@endsection
