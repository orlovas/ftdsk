@extends('layouts.help')

@section('title', __('help.topics.'.$topic['key']))

@section('content')
    <nav class="help-crumbs" aria-label="{{ __('help.path') }}"><a class="link" href="/{{ app()->getLocale() }}">{{ __('help.title') }}</a></nav>
    <h1 class="title">{{ __('help.topics.'.$topic['key']) }}</h1>
    <ul class="help-list">
        @foreach ($articles as $article)
            <li>
                <a class="link" href="/{{ app()->getLocale() }}/{{ $topic['slug'] }}/{{ $article['slug'] }}">{{ $article['title'] }}</a>
                <span class="muted">{{ $article['lead'] }}</span>
            </li>
        @endforeach
    </ul>
@endsection
