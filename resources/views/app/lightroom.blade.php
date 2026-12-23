@extends('layouts.app')

@section('title', __('lightroom.title'))
@section('page-class', 'page--narrow')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <h1 class="title">{{ __('lightroom.title') }}</h1>
    <p class="muted">{{ __('lightroom.lead') }}</p>
    <p class="muted small">{{ __('lightroom.idle_note', ['days' => $idleDays]) }}</p>

    @if ($downloadUrl === null)
        <p class="muted">{{ __('lightroom.download_soon') }}</p>
    @else
        <a class="link" href="{{ $downloadUrl }}">{{ __('lightroom.download') }}</a>
        <p class="muted small">{{ __('lightroom.selections') }}</p>
    @endif

    @if ($secret !== null)
        <div class="stack stack--tight">
            <label class="label" for="token-secret">{{ __('lightroom.new_token') }}</label>
            <input class="field stack__field" id="token-secret" type="text" value="{{ $secret }}" readonly autocomplete="off" spellcheck="false">
            @if ($replaced)
                <p class="notice" role="status">{{ __('lightroom.replaced') }}</p>
            @endif
            <p class="notice" role="status">{{ __('lightroom.once') }}</p>
        </div>
    @endif

    <ul class="rows">
        @foreach ($tokens as $token)
            <li class="rows__item">
                <div class="rows__main">
                    <span>{{ $token->name }}</span>
                    <span class="muted small">
                        @if ($token->last_used_at === null)
                            {{ __('lightroom.never_used') }}
                        @else
                            {{ __('lightroom.last_used', ['when' => \App\Support\DisplayTime::format($token->last_used_at)]) }}
                        @endif
                    </span>
                </div>
                <form method="post" action="{{ route('app.lightroom.tokens.revoke', ['token' => $token->id]) }}">
                    @csrf
                    <button class="link link--button" type="submit">{{ __('lightroom.revoke') }}</button>
                </form>
            </li>
        @endforeach
    </ul>

    <form class="stack" method="post" action="{{ route('app.lightroom.tokens.store') }}">
        @csrf
        <input type="hidden" name="form" value="{{ $formId }}">
        <div class="stack stack--tight">
            <label class="label" for="token-name">{{ __('lightroom.name') }}</label>
            <input class="field stack__field" id="token-name" name="name" type="text" maxlength="{{ \App\Models\ApiToken::NAME_LENGTH }}" required
                   value="{{ $secret === null ? old('name') : '' }}" @error('name') aria-invalid="true" @enderror>
            @error('name')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
        </div>
        <button class="button" type="submit">{{ __('lightroom.create') }}</button>
    </form>
@endsection
