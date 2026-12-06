{{-- C2: albumų sąrašas administravimui. Eilutes surenka AlbumsController, lentelė – bendra iš B1. --}}
@extends('admin.layout')

@section('title', __('admin.albums.title'))

@section('content')
    <h1 class="title">{{ __('admin.albums.title') }}</h1>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
@endsection
