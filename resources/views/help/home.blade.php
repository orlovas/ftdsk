@extends('layouts.help')

@section('title', __('help.title'))
@section('description', __('help.question'))

@section('content')
    <h1 class="title">{{ __('help.question') }}</h1>
    <ul class="help-topics">
        @foreach ($topics as $topic)
            {{-- Tema be straipsnių – be nuorodos: jos puslapio dar nėra. --}}
            <li>
                @if ($topic['count'] > 0)
                    <a class="link" href="/{{ app()->getLocale() }}/{{ $topic['slug'] }}">{{ __('help.topics.'.$topic['key']) }}</a>
                @else
                    <span>{{ __('help.topics.'.$topic['key']) }}</span>
                @endif
                <span class="muted">{{ trans_choice('help.count', $topic['count'], ['count' => $topic['count']]) }}</span>
            </li>
        @endforeach
    </ul>
@endsection
