@extends('layouts.app')

@section('title', __('ftdsk.albums.title'))

@section('page-class', 'page--albums')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    @if ($albums->isNotEmpty())
        <div class="split split--center albums__head">
            <h1 class="title">{{ __('ftdsk.albums.title') }}</h1>
            <a class="button" href="{{ route('app.albums.create') }}">{{ __('ftdsk.albums.new') }}</a>
        </div>
    @endif

    @include('app._email')

    @if ($albums->isEmpty())
        @include('partials.art.albums')
        <h1 class="title display-font">{{ __($allTrashed ? 'ftdsk.albums.none' : 'ftdsk.albums.empty') }}</h1>
        <p>{{ __($allTrashed ? 'ftdsk.albums.none_lead' : 'ftdsk.albums.empty_lead') }}</p>
        @if ($allTrashed)
            <p><a class="link" href="{{ route('app.trash') }}">{{ __('ftdsk.albums.none_trash') }}</a></p>
        @endif
        <a class="button button--start" href="{{ route('app.albums.create') }}">{{ __('ftdsk.albums.new') }}</a>
    @else
        <div class="table-scroll">
            <table class="table table--albums">
                <thead>
                    <tr>
                        <th scope="col" class="table__cover"><span class="visually-hidden">{{ __('ftdsk.albums.column.cover') }}</span></th>
                        <th scope="col">{{ __('ftdsk.albums.column.title') }}</th>
                        <th scope="col">{{ __('ftdsk.albums.column.date') }}</th>
                        <th scope="col">{{ __('ftdsk.albums.column.photos') }}</th>
                        <th scope="col">{{ __('ftdsk.albums.column.status') }}</th>
                        <th scope="col">{{ __('ftdsk.albums.column.access') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($albums as $album)
                        <tr>
                            <td class="table__cover">
                                @if ($covers[$album->id] !== null)
                                    <img class="cover-small" src="{{ $covers[$album->id] }}" width="48" height="48" alt="" loading="lazy">
                                @else
                                    <div class="cover-placeholder" aria-hidden="true"></div>
                                @endif
                            </td>
                            <td class="table__name">
                                <a class="table__title" href="{{ \App\Support\AlbumHome::url($album) }}">{{ $album->title }}</a>
                                @if (\App\Support\AlbumHome::isScreen($album))
                                    <a class="link small table__add" href="{{ route('app.albums.show', ['album' => $album->id]) }}">{{ __('ftdsk.albums.screen.add') }}</a>
                                @endif
                            </td>
                            <td class="table__date muted">{{ ($album->shot_on ?? $album->created_at)?->format('Y-m-d') }}</td>
                            <td class="table__count">
                                @if ($album->photos_uploading > 0)
                                    {{ __('ftdsk.upload.count', ['done' => $album->storedCount(), 'total' => $album->storedCount() + $album->photos_uploading]) }}
                                @else
                                    <span class="table__wide">{{ $album->storedCount() }}</span>
                                    <span class="table__narrow">{{ trans_choice('ftdsk.gallery.count', $album->storedCount(), ['count' => $album->storedCount()]) }}</span>
                                @endif
                            </td>
                            <td @class(['table__state', 'muted' => $album->state()?->isDone() !== true])>
                                {{ $album->state()?->label() }}
                                @if ($album->published_at !== null)
                                    <span class="muted small">{{ __('ftdsk.albums.published') }}</span>
                                @endif
                                @if ($album->blocked_at !== null)
                                    <span class="error small">{{ __('ftdsk.blocked.label') }}</span>
                                @endif
                                @if ($album->photos_problem > 0)
                                    <span class="muted small">{{ __('ftdsk.albums.problems', ['count' => $album->photos_problem]) }}</span>
                                @endif
                                @if ($album->photos_uploading > 0)
                                    <div class="meter table__progress" aria-hidden="true"><div class="meter__fill" style="width: {{ intdiv(100 * $album->storedCount(), $album->storedCount() + $album->photos_uploading) }}%"></div></div>
                                @endif
                            </td>
                            <td class="table__access"><a class="link" href="{{ route('app.albums.access', ['album' => $album->id]) }}">{{ ($album->access_mode ?? \App\Enums\AccessMode::Closed)->label() }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <p class="muted small">{{ $usage }}</p>
    @if ($albums->isNotEmpty())
        <p><a class="link" href="{{ route('app.export') }}">{{ __('export.link') }}</a></p>
    @endif
@endsection
