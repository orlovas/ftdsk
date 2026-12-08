{{-- Pranešimų apie turinį sąrašas (D-273). Eilutes surenka ReportsController, lentelė – bendra iš B1. --}}
@extends('admin.layout')

@section('title', __('admin.reports.title'))

@section('content')
    <h1 class="title">{{ __('admin.reports.title') }}</h1>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
@endsection
