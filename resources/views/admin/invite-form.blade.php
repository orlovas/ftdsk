{{-- W3: kvietimo išdavimo forma (D-209). Laukai kaip komandos ftdsk:invite; kodas – šviežias, kiekvienam veiksmui (D-203). --}}
@extends('admin.layout')

@section('title', __('admin.invites.new'))

@section('content')
    <h1 class="title">{{ __('admin.invites.new') }}</h1>

    <form class="form-contents" method="post" action="{{ route('admin.invites.store') }}">
        @csrf
        <label class="label" for="invite-plan">{{ __('admin.invites.column.plan') }}</label>
        <select class="field" id="invite-plan" name="plan" required>
            @foreach ($plans as $plan)
                <option value="{{ $plan }}" @selected(old('plan', $plans[0]) === $plan)>{{ $plan }}</option>
            @endforeach
        </select>
        @error('plan')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <label class="label" for="invite-days">{{ __('admin.issue.days') }}</label>
        <input class="field" id="invite-days" name="days" type="number" min="1" max="{{ $maxDays }}" value="{{ old('days') }}" aria-describedby="invite-days-hint">
        <p class="muted small" id="invite-days-hint">{{ __('admin.issue.days_hint', ['default' => $defaultDays, 'max' => $maxDays]) }}</p>
        @error('days')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <label class="label" for="invite-slug">{{ __('admin.issue.slug') }}</label>
        <input class="field" id="invite-slug" name="slug" type="text" value="{{ old('slug') }}" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="invite-slug-hint">
        <p class="muted small" id="invite-slug-hint">{{ __('admin.issue.slug_hint') }}</p>
        @error('slug')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <label class="label" for="invite-code">{{ __('admin.step_up.code') }}</label>
        <input class="field" id="invite-code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" required autocomplete="one-time-code">
        @error('code')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <button class="button" type="submit">{{ __('admin.issue.submit') }}</button>
    </form>
@endsection
