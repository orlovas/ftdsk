{{-- C3: nuotraukų sąrašas administravimui. Filtrai – GET forma, kaip /admin/log; lentelė – bendra iš B1. --}}
@extends('admin.layout')

@section('title', __('admin.photos.title'))

@section('content')
    <h1 class="title">{{ __('admin.photos.title') }}</h1>

    <form class="split" method="get" action="{{ route('admin.photos') }}">
        <span>
            <label class="label" for="photos-status">{{ __('admin.photos.filter') }}</label>
            <select class="field" id="photos-status" name="status">
                <option value="">{{ __('admin.photos.all') }}</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($value === $current)>{{ $label }}</option>
                @endforeach
            </select>
        </span>
        <span>
            <label class="label" for="photos-stuck">
                <input type="checkbox" id="photos-stuck" name="stuck" value="1" @checked($stuck)>
                {{ __('admin.photos.stuck') }}
            </label>
        </span>
        <button class="button" type="submit">{{ __('admin.photos.apply') }}</button>
    </form>

    @include('admin._table', ['columns' => $columns, 'rows' => $rows, 'paginator' => $paginator])
@endsection
