{{-- C4: sugedusios užduotys ir eilių gylis. Eilutes surenka JobsController, lentelės – bendros iš B1. --}}
@extends('admin.layout')

@section('title', __('admin.jobs.title'))

@section('content')
    <h1 class="title">{{ __('admin.jobs.title') }}</h1>

    <h2 class="label">{{ __('admin.jobs.failed') }}</h2>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])

    <h2 class="label">{{ __('admin.jobs.queues') }}</h2>
    @include('admin._table', ['columns' => $queueColumns, 'rows' => $queueRows])
@endsection
