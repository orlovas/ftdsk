@extends('layouts.help')

@section('title', __('help.title'))
@section('description', __('help.question'))

@section('content')
    <div class="help-hero">
        <h1 class="help-title display-font">{{ __('help.question') }}</h1>
    </div>
    <ul class="help-tiles">
        @foreach ($topics as $topic)
            {{-- Tema be straipsnių – be nuorodos: jos puslapio dar nėra. --}}
            <li>
                <{{ $topic['count'] > 0 ? 'a' : 'div' }} class="help-tile" @if ($topic['count'] > 0) href="/{{ app()->getLocale() }}/{{ $topic['slug'] }}" @endif>
                    <img src="{{ asset('img/landing/'.$topic['photo'].'.webp') }}" width="800" height="533" alt="" @if ($loop->index >= 3) loading="lazy" @endif>
                    <span class="help-tile__row">
                        <span class="help-tile__name display-font">{{ __('help.topics.'.$topic['key']) }}</span>
                        <span class="muted">{{ trans_choice('help.count', $topic['count'], ['count' => $topic['count']]) }}</span>
                    </span>
                </{{ $topic['count'] > 0 ? 'a' : 'div' }}>
            </li>
        @endforeach
    </ul>
@endsection
