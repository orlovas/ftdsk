@extends('layouts.help')

@section('title', __('help.topics.'.$topic['key']))

@section('content')
    <nav class="help-crumbs" aria-label="{{ __('help.path') }}"><a href="/{{ app()->getLocale() }}">{{ __('help.title') }}</a></nav>
    <h1 class="help-title display-font">{{ __('help.topics.'.$topic['key']) }}</h1>
    <ul class="help-list">
        @foreach ($articles as $article)
            <li>
                <a href="/{{ app()->getLocale() }}/{{ $topic['slug'] }}/{{ $article['slug'] }}">
                    <strong>{{ $article['title'] }}</strong>
                    <span class="muted">{{ $article['lead'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endsection
