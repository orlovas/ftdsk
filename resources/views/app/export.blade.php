@extends('layouts.account-form')

@section('title', __('export.title'))
@section('lead', __('export.lead'))
@section('back')
    <a class="link form__back" href="{{ route('app.albums') }}">{{ __('export.back') }}</a>
@endsection

@section('form')
    @if ($pending || $errors->has('export'))
        <div class="form__notes">
            @error('export')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            @if ($pending)
                <p role="status">{{ __('export.pending') }}</p>
            @endif
        </div>
    @endif

    @if ($until !== null)
        <section class="form__group" aria-labelledby="export-files">
            <h2 class="form__label" id="export-files">{{ __('export.files') }}</h2>
            <div class="form__content">
                <p role="status">{{ __('export.ready', ['until' => $until]) }}</p>
                <ul class="rows">
                    <li class="rows__item">
                        <div class="rows__main form__fact"><span>{{ __('export.data') }}</span><span class="muted small">{{ __('export.data_hint') }}</span></div>
                        <a class="link" href="{{ route('app.export.data') }}">{{ __('export.download') }}</a>
                    </li>
                    @foreach ($albums as $album)
                        @foreach ($album['parts'] as $part)
                            <li class="rows__item">
                                <div class="rows__main form__fact"><span>{{ $album['title'] }}</span><span class="muted small">{{ $part['name'] }}, {{ $part['size'] }}</span></div>
                                <a class="link" href="{{ $part['url'] }}">{{ __('export.download') }}</a>
                            </li>
                        @endforeach
                        @if ($album['changing'])
                            <li class="rows__item">
                                <div class="rows__main form__fact"><span>{{ $album['title'] }}</span><span class="muted small">{{ __('export.rebuilding') }}</span></div>
                            </li>
                        @endif
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @if ($blocked !== [] || $failed !== [])
        <section class="form__group" aria-labelledby="export-missing">
            <h2 class="form__label" id="export-missing">{{ __('export.missing') }}</h2>
            <div class="form__content stack">
                @foreach ($blocked as $title)
                    <p>{{ __('export.blocked', ['title' => $title]) }}</p>
                @endforeach
                @foreach ($failed as $album)
                    <p>{{ __('export.failed', $album) }}</p>
                @endforeach
            </div>
        </section>
    @endif

    @if (! $canAsk || ! $pending)
        <section class="form__group" aria-labelledby="export-new">
            <h2 class="form__label" id="export-new">{{ __('export.new') }}</h2>
            <div class="form__content">
                @if (! $canAsk)
                    <p class="muted">{{ __('export.email_required') }}</p>
                @elseif ($nextAt === null)
                    <form method="post" action="{{ route('app.export.store') }}">
                        @csrf
                        <button class="button" type="submit">{{ __('export.submit') }}</button>
                    </form>
                @else
                    <p class="muted">{{ __('export.too_soon', ['date' => $nextAt]) }}</p>
                @endif
            </div>
        </section>
    @endif
@endsection
