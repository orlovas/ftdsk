@extends('layouts.help')

@section('title', $title)
@section('description', $lead)

@section('content')
    <nav class="help-crumbs" aria-label="{{ __('help.path') }}">
        <a class="link" href="/{{ app()->getLocale() }}">{{ __('help.title') }}</a>
        <span aria-hidden="true">/</span>
        <a class="link" href="/{{ app()->getLocale() }}/{{ $topic['slug'] }}">{{ __('help.topics.'.$topic['key']) }}</a>
    </nav>
    <div class="help-article">
        <article class="help-article__body">
            <h1 class="title">{{ $title }}</h1>
            <p class="help-article__lead">{{ $lead }}</p>
            {{ $body }}
        </article>
        <aside class="help-article__aside" aria-labelledby="help-siblings">
            <p id="help-siblings"><strong>{{ __('help.topics.'.$topic['key']) }}</strong></p>
            <ul class="help-list">
                @foreach ($siblings as $slug => $name)
                    <li><a class="link" href="/{{ app()->getLocale() }}/{{ $topic['slug'] }}/{{ $slug }}" @if ((string) $slug === $current) aria-current="page" @endif>{{ $name }}</a></li>
                @endforeach
            </ul>
        </aside>
    </div>
@endsection
