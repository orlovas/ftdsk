{{-- Paskyros puslapis (šiukšlinė, įrenginiai ir pan.): antraštė kaip albumo ekrano, grupės – @section('form') su .form__group. --}}
@extends('layouts.app')

@section('page-class', 'page--form')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/album.css') }}?v={{ filemtime(public_path('css/album.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/forms.css') }}?v={{ filemtime(public_path('css/forms.css')) }}">
@endpush

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <div class="album__head form__head">
        @yield('back')
        <div class="album__name">
            <h1 class="album__title display-font">@yield('title')</h1>
            @hasSection('lead')
                <p class="muted small form__lead">@yield('lead')</p>
            @endif
        </div>
    </div>
    @yield('form')
@endsection
