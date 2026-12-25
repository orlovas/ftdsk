@extends('layouts.album-form')

@section('form')
    <section class="form__section" aria-labelledby="guests-list">
        <h2 class="form__heading" id="guests-list">{{ __('guests.title') }}</h2>

        @if (session('guests_saved'))
            <p role="status">{{ __('guests.saved') }}</p>
        @endif
        @foreach ($errors->all() as $message)
            <p class="error" role="alert">{{ $message }}</p>
        @endforeach

        @if ($guests->isEmpty())
            <p class="muted">{{ __('guests.none') }}</p>
        @else
            <ul class="rows">
                @foreach ($guests as $row)
                    <li class="rows__item form__guest">
                        <div class="rows__main form__guest-email">
                            <strong>{{ $row['guest']->email }}</strong>
                            <span class="muted small">{{ __('guests.unverified') }}</span>
                            @if ($row['guest']->instruction !== null)
                                <span class="muted small">{{ $row['guest']->instruction }}</span>
                            @endif
                        </div>
                        <div class="rows__main form__guest-state">
                            <span>{{ $row['guest']->pick_limit === null ? __('guests.marked', ['count' => $row['count']]) : __('guests.marked_of', ['count' => $row['count'], 'limit' => $row['guest']->pick_limit]) }}</span>
                            @if ($row['guest']->submitted_at !== null)
                                <span class="muted small">{{ __('guests.submitted', ['when' => \App\Support\DisplayTime::format($row['guest']->submitted_at)]) }}</span>
                            @endif
                            @if ($row['deleted'] > 0)
                                <span class="muted small">{{ __('guests.deleted', ['count' => $row['deleted']]) }}</span>
                            @endif
                            @if ($row['taken']['zip'])
                                <span class="muted small">{{ __('guests.downloaded.zip') }}</span>
                            @endif
                            @if ($row['taken']['raw'] > 0)
                                <span class="muted small">{{ __('guests.downloaded.raw', ['count' => $row['taken']['raw']]) }}</span>
                            @endif
                        </div>
                        <div class="actions form__actions form__guest-more">
                            @if ($row['count'] > 0)
                                <details>
                                    <summary class="link">{{ __('guests.files') }}</summary>
                                    <p class="small">{{ $row['names'] }}</p>
                                </details>
                            @endif
                            @foreach (['photo', 'web'] as $kind)
                                @if ($row['taken'][$kind] !== [])
                                    <details>
                                        <summary class="link">{{ __('guests.downloaded.'.$kind, ['count' => count($row['taken'][$kind])]) }}</summary>
                                        <p class="small">{{ implode(', ', $row['taken'][$kind]) }}</p>
                                    </details>
                                @endif
                            @endforeach
                            @if ($row['guest']->submitted_at !== null)
                                <form method="post" action="{{ route('app.albums.guests.reopen', ['album' => $album->id, 'guest' => $row['guest']->id]) }}">
                                    @csrf
                                    <button class="link link--button" type="submit">{{ __('guests.reopen') }}</button>
                                </form>
                            @endif
                            <details>
                                <summary class="link">{{ __('guests.delete') }}</summary>
                                <p class="small">{{ __('guests.delete_warning') }}</p>
                                <form method="post" action="{{ route('app.albums.guests.delete', ['album' => $album->id, 'guest' => $row['guest']->id]) }}">
                                    @csrf
                                    <button class="link link--button" type="submit">{{ __('guests.delete_confirm') }}</button>
                                </form>
                            </details>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="form__section" aria-labelledby="guests-request">
        <h2 class="form__heading" id="guests-request">{{ __('guests.request.title') }}</h2>
        <p class="muted small">{{ __('guests.request.hint') }}</p>
        <form class="stack" method="post" action="{{ route('app.albums.guests.store', ['album' => $album->id]) }}">
            @csrf
            <div class="stack stack--tight">
                <label class="label" for="guest-email">{{ __('guests.request.email') }}</label>
                <input class="field stack__field" id="guest-email" name="email" type="email" value="{{ old('email') }}" required>
            </div>
            <div class="stack stack--tight">
                <label class="label" for="guest-limit">{{ __('guests.request.limit') }}</label>
                <input class="field field--days" id="guest-limit" name="pick_limit" type="number" inputmode="numeric" min="1" max="{{ $maxLimit }}" value="{{ old('pick_limit') }}" required>
            </div>
            <div class="stack stack--tight">
                <label class="label" for="guest-instruction">{{ __('guests.request.instruction') }}</label>
                <input class="field stack__field" id="guest-instruction" name="instruction" type="text" maxlength="{{ \App\Models\Guest::INSTRUCTION_LENGTH }}" value="{{ old('instruction') }}">
            </div>
            <button class="button" type="submit">{{ __('guests.request.save') }}</button>
        </form>
    </section>

    <section class="form__section" aria-labelledby="guests-ask">
        <h2 class="form__heading" id="guests-ask">{{ __('guests.ask.title') }}</h2>
        <form class="stack" method="post" action="{{ route('app.albums.guests.ask', ['album' => $album->id]) }}">
            @csrf
            <fieldset class="choices stack__field">
                <legend class="visually-hidden">{{ __('guests.ask.title') }}</legend>
                @foreach (\App\Enums\GuestEmailAsk::offered() as $case)
                    <label class="choice__label form__choice">
                        <input type="radio" name="ask" value="{{ $case->value }}" @checked($album->guest_email_ask === $case)>
                        {{ __('guests.ask.'.$case->value) }}
                    </label>
                @endforeach
            </fieldset>
            <button class="button button--outline" type="submit">{{ __('guests.ask.save') }}</button>
        </form>
    </section>
@endsection
