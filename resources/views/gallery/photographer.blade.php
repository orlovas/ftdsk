@extends('layouts.gallery')

@section('title', $author['name'])

@section('head')
    <meta property="og:title" content="{{ $author['name'] }}">
    <meta property="og:url" content="{{ $address }}">
@endsection

@section('content')
    <main class="gallery__footer gallery__footer--alone">
        <h1 class="gallery__author">{{ $author['name'] }}</h1>
        @include('gallery.partials.author-links')
        @include('gallery.partials.bottom', ['report' => true])
    </main>
@endsection
