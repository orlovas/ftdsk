{{-- C1: kvietimų sąrašas administravimui. Eilutes surenka InvitesController, lentelė – bendra iš B1. --}}
@extends('admin.layout')

@section('title', __('admin.invites.title'))

@section('content')
    <h1 class="title">{{ __('admin.invites.title') }}</h1>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
@endsection
