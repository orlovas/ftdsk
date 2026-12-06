@extends('admin.layout')

@section('title', __('admin.log.title'))

@section('content')
    <h1 class="title">{{ __('admin.log.title') }}</h1>

    <form class="split" method="get" action="{{ route('admin.log') }}">
        <span>
            <label class="label" for="log-action">{{ __('admin.log.filter') }}</label>
            <select class="field" id="log-action" name="action">
                <option value="">{{ __('admin.log.all') }}</option>
                @foreach ($actions as $value)
                    <option value="{{ $value }}" @selected($value === $current)>{{ $value }}</option>
                @endforeach
            </select>
        </span>
        <button class="button" type="submit">{{ __('admin.log.apply') }}</button>
    </form>

    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
@endsection
