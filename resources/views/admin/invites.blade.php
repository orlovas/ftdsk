{{-- C1: kvietimų sąrašas administravimui. Eilutes surenka InvitesController, lentelė – bendra iš B1. Nuoroda į W3 formą – tik tam, kas gali išduoti. --}}
@extends('admin.layout')

@section('title', __('admin.invites.title'))

@section('content')
    <h1 class="title">{{ __('admin.invites.title') }}</h1>
    @if ($canIssue)
        <p><a class="link" href="{{ route('admin.invites.create') }}">{{ __('admin.invites.new') }}</a></p>
    @endif
    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
@endsection
