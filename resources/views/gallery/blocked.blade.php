{{-- Galerija užblokuota operatoriaus (D-272): be pavadinimo ir be nuotraukų, failai neištrinti. --}}
@extends('layouts.gallery')

@section('title', __('ftdsk.blocked.title'))

@section('content')
    <main class="page page--narrow">
        <h1 class="title">{{ __('ftdsk.blocked.title') }}</h1>
        <p class="muted">{{ __('ftdsk.blocked.guest') }}</p>
    </main>
    <footer class="gallery__footer">
        @include('gallery.partials.bottom', ['report' => false])
    </footer>
@endsection
