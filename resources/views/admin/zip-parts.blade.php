{{-- C5: ZIP dalių sąrašas administravimui. Eilutes surenka ZipPartsController, lentelė – bendra iš B1. --}}
@extends('admin.layout')

@section('title', __('admin.zip_parts.title'))

@section('content')
    <h1 class="title">{{ __('admin.zip_parts.title') }}</h1>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
@endsection
