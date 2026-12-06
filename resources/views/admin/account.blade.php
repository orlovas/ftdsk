{{-- C1: vienos paskyros ekranas: laukai, albumai (kaip C2), kvietimai, įrenginiai. Peržiūrą įrašo AccountController. --}}
@extends('admin.layout')

@section('title', __('admin.account.title'))

@section('content')
    <h1 class="title">{{ __('admin.account.title') }}</h1>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows])

    <h2 class="label">{{ __('admin.account.albums') }}</h2>
    @include('admin._table', ['columns' => $albumColumns, 'rows' => $albumRows, 'paginator' => $albums])

    <h2 class="label">{{ __('admin.account.invites') }}</h2>
    @include('admin._table', ['columns' => $inviteColumns, 'rows' => $inviteRows, 'paginator' => $invites])

    <h2 class="label">{{ __('admin.account.devices') }}</h2>
    @include('admin._table', ['columns' => $deviceColumns, 'rows' => $deviceRows])
@endsection
