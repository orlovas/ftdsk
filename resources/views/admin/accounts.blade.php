{{-- C1: paskyrų sąrašas administravimui. Eilutes surenka AccountsController, lentelė – bendra iš B1. --}}
@extends('admin.layout')

@section('title', __('admin.accounts.title'))

@section('content')
    <h1 class="title">{{ __('admin.accounts.title') }}</h1>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
@endsection
