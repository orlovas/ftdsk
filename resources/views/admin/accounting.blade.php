{{-- Mėnesio CSV buhalterijai (D-477, D-490): tik owner, su šviežiu kodu. --}}
@extends('admin.layout')

@section('title', __('admin.accounting.title'))

@section('content')
    <h1 class="title">{{ __('admin.accounting.title') }}</h1>
    <p class="muted small">{{ __('admin.accounting.hint') }}</p>

    @if ($canExport)
        <form class="form-contents" method="post" action="{{ route('admin.accounting.export') }}">
            @csrf
            <label class="label" for="accounting-month">{{ __('admin.accounting.month') }}</label>
            <input class="field" id="accounting-month" name="month" type="month" min="{{ $first }}" max="{{ $last }}" value="{{ old('month', $month) }}" placeholder="{{ $month }}" required>
            @error('month')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            @include('admin._step_up', ['id' => 'accounting-code'])
            <button class="button" type="submit">{{ __('admin.accounting.submit') }}</button>
        </form>
    @else
        <p>{{ __('admin.accounting.owner_only') }}</p>
    @endif
@endsection
