@extends('layouts.app')

@php
    /** @var array{title: string, date_line: string, intro: list<string>, blocks: list<array<string, mixed>>, sections: list<array{number: string, title: string, blocks: list<array<string, mixed>>}>} $doc */
    $doc = __('legal.'.$document);
    $notice = (string) __('legal.translation_notice');
    $labels = (array) __('legal.link_labels');
    $baseMap = [
        ':company' => e($replacements['company']),
        ':code' => e($replacements['code']),
        ':address' => e($replacements['address']),
        ':date' => e($replacements['date']),
        '[[b]]' => '<strong>',
        '[[/b]]' => '</strong>',
        e((string) $labels['report']) => '<a class="legal__link" href="'.e($links['report']).'">'.e((string) $labels['report']).'</a>',
        e((string) $labels['subprocessors']) => '<a class="legal__link" href="'.e($links['subprocessors']).'">'.e((string) $labels['subprocessors']).'</a>',
    ];
    $crossDocMap = $baseMap + [
        e((string) $labels['dpa']) => '<a class="legal__link" href="'.e($links['dpa']).'">'.e((string) $labels['dpa']).'</a>',
        e((string) $labels['privacy']) => '<a class="legal__link" href="'.e($links['privacy']).'">'.e((string) $labels['privacy']).'</a>',
    ];
    $renderText = static fn (string $text, bool $crossDoc = false): string => strtr(e($text), $crossDoc ? $crossDocMap : $baseMap);
@endphp

@section('title', $doc['title'])
@section('page-class', 'page--legal')

@section('content')
    <h1 class="title">{{ $doc['title'] }}</h1>

    @if ($draft)
        <p class="legal__draft">{{ __('legal.draft') }}</p>
    @endif

    {{-- Tekstas escape'inamas visas; tik kintamieji, [[b]] ir nustatytos nuorodos pakeičiami saugiu HTML. --}}
    <p class="muted">{!! $renderText($doc['date_line']) !!}</p>

    @if ($notice !== '')
        <p class="muted legal__notice"><em>{{ $notice }}</em></p>
    @endif

    @foreach ($doc['intro'] as $paragraph)
        <p class="legal__text">{!! $renderText($paragraph) !!}</p>
    @endforeach

    @include('legal._blocks', ['blocks' => $doc['blocks'], 'document' => $document, 'renderText' => $renderText])

    @foreach ($doc['sections'] as $section)
        <section class="legal__section" id="{{ $section['number'] }}">
            <h2 class="legal__heading">{{ $section['number'] }}. {{ $section['title'] }}</h2>
            @include('legal._blocks', ['blocks' => $section['blocks'], 'document' => $document, 'renderText' => $renderText])
        </section>
    @endforeach
@endsection
