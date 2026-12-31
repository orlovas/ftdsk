@extends('layouts.help')

@section('title', $title)
@section('description', $lead)

@section('content')
    <nav class="help-crumbs" aria-label="{{ __('help.path') }}">
        <a href="/{{ app()->getLocale() }}">{{ __('help.title') }}</a>
        <span aria-hidden="true">/</span>
        <a href="/{{ app()->getLocale() }}/{{ $topic['slug'] }}">{{ __('help.topics.'.$topic['key']) }}</a>
    </nav>
    <div class="help-article">
        <article class="help-text">
            <h1 class="help-title display-font">{{ $title }}</h1>
            <p class="help-lead">{{ $lead }}</p>
            {{ $body }}
        </article>
        <aside class="help-side" aria-labelledby="help-siblings">
            <p id="help-siblings">{{ __('help.topics.'.$topic['key']) }}</p>
            <ul>
                @foreach ($siblings as $slug => $name)
                    <li><a href="/{{ app()->getLocale() }}/{{ $topic['slug'] }}/{{ $slug }}" @if ((string) $slug === $current) aria-current="page" @endif>{{ $name }}</a></li>
                @endforeach
            </ul>
        </aside>
    </div>
@endsection
