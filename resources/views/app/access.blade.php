@extends('layouts.app')

@section('title', $album->title)
@section('page-class', 'page--narrow')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <a class="link" href="{{ route('app.albums.show', ['album' => $album->id]) }}">{{ __('ftdsk.access.back') }}</a>
    <p class="label">{{ __('ftdsk.access.title') }}</p>
    <h1 class="title">{{ $album->title }}</h1>

    @if (session('access_saved'))
        <p role="status">{{ __('ftdsk.access.saved') }}</p>
    @endif

    <div>
        <p>{{ __('ftdsk.access.current', ['mode' => $current->label()]) }}</p>
        @if ($state !== null)
            <p class="muted">{{ $state }}</p>
        @endif
    </div>

    {{-- Laukeliai matomi tik pažymėtam režimui (CSS :has); be jo matomi visi, o nepažymėtų serveris neskaito.
         novalidate: naršyklė netikrina ir paslėptų laukelių, o klaidas rodo serveris. --}}
    <form class="form-contents" method="post" action="{{ route('app.albums.access.update', ['album' => $album->id]) }}" novalidate>
        @csrf
        <fieldset class="choices">
            <legend class="visually-hidden">{{ __('ftdsk.access.title') }}</legend>
            <ul class="rows">
                @foreach (\App\Enums\AccessMode::cases() as $mode)
                    <li class="rows__item">
                        <div class="rows__main">
                            <label class="choice__label">
                                <input type="radio" name="mode" value="{{ $mode->value }}" aria-describedby="access-hint-{{ $mode->value }}" @checked(old('mode', $current->value) === $mode->value)>
                                {{ $mode->label() }}
                            </label>
                            <p class="choice__hint muted small" id="access-hint-{{ $mode->value }}">{{ __('ftdsk.access.hint.'.$mode->value) }}</p>

                            @if ($mode === \App\Enums\AccessMode::Password)
                                <div class="choice__extra">
                                    @include('app._access-password', ['name' => 'password', 'label' => __('ftdsk.access.password'), 'isSet' => $hasPassword])
                                </div>
                            @elseif ($mode === \App\Enums\AccessMode::Temporary)
                                <div class="choice__extra">
                                    @include('app._access-password', ['name' => 'temporary_password', 'label' => __('ftdsk.access.temporary_password'), 'isSet' => $hasTemporary])
                                    <label class="label" for="access-temporary-days">{{ __('ftdsk.access.days') }}</label>
                                    <input class="field field--days" id="access-temporary-days" name="temporary_days" type="number" inputmode="numeric" min="1" max="{{ $maxDays }}" value="{{ $days }}">
                                    @error('temporary_days')
                                        <p class="error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </fieldset>

        @error('mode')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <div>
            <button class="button" type="submit">{{ __('ftdsk.access.save') }}</button>
        </div>
    </form>

    @include('app._download-pin')
@endsection
