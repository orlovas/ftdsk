@extends('layouts.app')

@section('title', __('export.title'))
@section('page-class', 'page--narrow')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <a class="link" href="{{ route('app.albums') }}">{{ __('export.back') }}</a>
    <h1 class="title">{{ __('export.title') }}</h1>
    <p class="muted">{{ __('export.lead') }}</p>

    @error('export')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror

    @if ($pending)
        <p role="status">{{ __('export.pending') }}</p>
    @endif
    @if ($until !== null)
        <p role="status">{{ __('export.ready', ['until' => $until]) }}</p>
        <ul class="rows">
            <li class="rows__item">
                <span class="rows__main"><strong>{{ __('export.data') }}</strong><span class="muted small">{{ __('export.data_hint') }}</span></span>
                <a class="link" href="{{ route('app.export.data') }}">{{ __('export.download') }}</a>
            </li>
            @foreach ($albums as $album)
                @foreach ($album['parts'] as $part)
                    <li class="rows__item">
                        <span class="rows__main"><strong>{{ $album['title'] }}</strong><span class="muted small">{{ $part['name'] }}, {{ $part['size'] }}</span></span>
                        <a class="link" href="{{ $part['url'] }}">{{ __('export.download') }}</a>
                    </li>
                @endforeach
                @if ($album['changing'])
                    <li class="rows__item">
                        <span class="rows__main"><strong>{{ $album['title'] }}</strong><span class="muted small">{{ __('export.rebuilding') }}</span></span>
                    </li>
                @endif
            @endforeach
        </ul>
    @endif

    @foreach ($blocked as $title)
        <p class="muted small">{{ __('export.blocked', ['title' => $title]) }}</p>
    @endforeach

    @foreach ($failed as $title => $count)
        <p class="muted small">{{ __('export.failed', ['title' => $title, 'count' => $count]) }}</p>
    @endforeach

    @if (! $canAsk)
        <p class="muted">{{ __('export.email_required') }}</p>
    @elseif (! $pending && $nextAt === null)
        <form method="post" action="{{ route('app.export.store') }}">
            @csrf
            <button class="button" type="submit">{{ __('export.submit') }}</button>
        </form>
    @elseif (! $pending)
        <p class="muted small">{{ __('export.too_soon', ['date' => $nextAt]) }}</p>
    @endif
@endsection
