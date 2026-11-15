@extends('layouts.app')

@section('title', __('ftdsk.albums.title'))

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <h1 class="title">{{ __('ftdsk.albums.title') }}</h1>
    <p class="muted">{{ __('ftdsk.albums.empty') }}</p>
@endsection
