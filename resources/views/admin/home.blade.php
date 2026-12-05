@extends('layouts.app')

{{-- Laikinas pradinis puslapis, kol B1 atneš administravimo išdėstymą. --}}
@section('title', __('admin.home.title'))

@section('content')
    <h1 class="title">{{ __('admin.home.title') }}</h1>
    <p>{{ __('admin.home.signed_in', ['email' => auth('admin')->user()?->email]) }}</p>

    <form method="post" action="{{ route('admin.logout') }}">
        @csrf
        <button class="button" type="submit">{{ __('admin.logout') }}</button>
    </form>
@endsection
