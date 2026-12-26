@extends('layouts.account-form')

@section('title', __('lightroom.title'))
@section('lead', __('lightroom.lead'))

@section('form')
    <section class="form__group" aria-labelledby="lightroom-plugin">
        <h2 class="form__label" id="lightroom-plugin">{{ __('lightroom.plugin') }}</h2>
        <div class="form__content stack">
            @if ($downloadUrl === null)
                <p class="muted">{{ __('lightroom.download_soon') }}</p>
            @else
                <a class="button button--outline" href="{{ $downloadUrl }}">{{ __('lightroom.download') }}</a>
                <p class="muted small">{{ __('lightroom.selections') }}</p>
            @endif
        </div>
    </section>

    <section class="form__group" aria-labelledby="lightroom-new">
        <h2 class="form__label" id="lightroom-new">{{ __('lightroom.new_token') }}</h2>
        <div class="form__content stack">
            @if ($secret !== null)
                <div class="stack stack--tight notice">
                    <input class="field stack__field" id="token-secret" type="text" value="{{ $secret }}" readonly autocomplete="off" spellcheck="false" aria-labelledby="lightroom-new">
                    @if ($replaced)
                        <p role="status">{{ __('lightroom.replaced') }}</p>
                    @endif
                    <p role="status">{{ __('lightroom.once') }}</p>
                </div>
            @endif
            <p>{{ __('lightroom.how') }}</p>
            <form class="stack stack__field" method="post" action="{{ route('app.lightroom.tokens.store') }}">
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
        </div>
    </section>

    @if ($tokens->isNotEmpty())
        <section class="form__group" aria-labelledby="lightroom-tokens">
            <h2 class="form__label" id="lightroom-tokens">{{ __('lightroom.tokens') }}</h2>
            <ul class="rows form__content">
                @foreach ($tokens as $token)
                    <li class="rows__item">
                        <div class="rows__main form__fact">
                            <span>{{ $token->name }}</span>
                            <span class="muted small">{{ $token->last_used_at === null ? __('lightroom.never_used') : __('lightroom.last_used', ['when' => \App\Support\DisplayTime::format($token->last_used_at)]) }}</span>
                        </div>
                        <form method="post" action="{{ route('app.lightroom.tokens.revoke', ['token' => $token->id]) }}">
                            @csrf
                            <button class="link link--button" type="submit">{{ __('lightroom.revoke') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <p class="muted small form__after">{{ __('lightroom.idle_note', ['days' => $idleDays]) }}</p>
@endsection
