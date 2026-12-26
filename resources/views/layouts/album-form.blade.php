{{-- Albumo nustatymų puslapis: ta pati antraštė kaip albumo ekrano, kairėje visi nustatymai, turinys – @section('form'). --}}
@extends('layouts.app')

@inject('screen', \App\Services\AlbumScreen::class)

@section('title', $album->title)
@section('page-class', 'page--form')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/album.css') }}?v={{ filemtime(public_path('css/album.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/forms.css') }}?v={{ filemtime(public_path('css/forms.css')) }}">
@endpush

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    @php($head = $screen->head($album))
    <div class="album__head">
        <a class="link form__back" href="{{ \App\Support\AlbumHome::url($album) }}">{{ __('ftdsk.access.back') }}</a>
        <div class="album__name">
            <h1 class="album__title display-font">{{ $album->title }}</h1>
            <p class="muted small">{{ $head['date'] }} · {{ $head['status'] }}</p>
        </div>
    </div>
    <div class="album__body">
        @include('app._album-nav')
        <div class="form__main @yield('form-class')">
            @yield('form')
        </div>
    </div>
@endsection
