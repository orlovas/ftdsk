@extends('layouts.app')

@section('title', __('ftdsk.slug_change.title'))
@section('page-class', 'page--narrow')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <h1 class="title">{{ __('ftdsk.slug_change.title') }}</h1>
    <p class="muted">{{ __('ftdsk.slug_change.lead', ['host' => $host]) }}</p>

    @if (session('slug_saved'))
        <p role="status">{{ __('ftdsk.slug_change.saved') }}</p>
    @endif

    @if ($locked)
        <p><strong>{{ $host }}/{{ $account->slug }}</strong></p>
        <p class="muted">{{ __('ftdsk.slug_change.locked') }}</p>
    @else
        <form class="stack" method="post" action="{{ route('app.slug.update') }}">
            @csrf
            <div class="stack stack--tight">
                <label class="label" for="slug-input">{{ __('ftdsk.slug_change.label') }}</label>
                <input class="field stack__field" id="slug-input" name="slug" type="text" value="{{ old('slug', $account->slug) }}" required
                       autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="slug-input-hint" @error('slug') aria-invalid="true" @enderror>
                <p class="muted small" id="slug-input-hint">{{ __('ftdsk.slug_change.hint', ['min' => (int) config('ftdsk.account.slug_min_length'), 'max' => (int) config('ftdsk.account.slug_max_length')]) }}</p>
                @error('slug')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <button class="button" type="submit">{{ __('ftdsk.slug_change.save') }}</button>
        </form>
    @endif
@endsection
