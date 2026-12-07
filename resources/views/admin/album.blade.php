{{-- C2: vieno albumo kortelė (R2): eilutė, blokavimas, šio albumo pranešimai. Peržiūrą įrašo AlbumController. --}}
@extends('admin.layout')

@section('title', __('admin.album.title'))

@section('content')
    <h1 class="title">{{ __('admin.album.title') }}</h1>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows])

    @include('admin._block', ['album' => $album, 'reportId' => null, 'canBlock' => $canBlock, 'canUnblock' => $canUnblock])

    <h2 class="label">{{ __('admin.album.reports') }}</h2>
    @include('admin._table', ['columns' => $reportColumns, 'rows' => $reportRows])
@endsection
