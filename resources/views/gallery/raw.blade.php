@extends('layouts.gallery')

@section('title', $album->title)

@section('content')
    <main class="page page--narrow">
        <h1 class="title">{{ $album->title }}</h1>
        <p class="muted">{{ __('ftdsk.gallery.raw.lead') }}</p>
        @include('gallery.partials.favorites-bar')
        @include('partials.raw-download')
        <a class="link" href="{{ $back }}">{{ __('ftdsk.gallery.back') }}</a>
    </main>
    @php
        $rawFavorites = [
            'ask' => $album->guest_email_ask->value,
            'csrf' => (string) csrf_token(),
            'urls' => [
                'state' => $back.'/favorites',
                'guest' => $back.'/favorites/guest',
                'submit' => $back.'/favorites/submit',
                'mark' => $back.'/favorites/{photo}',
            ],
        ];
    @endphp
    @include('gallery.partials.favorites', ['favorites' => $rawFavorites, 'page' => 'raw'])
@endsection
