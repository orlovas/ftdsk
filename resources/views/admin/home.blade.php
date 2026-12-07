{{-- E1: pradinis administravimo ekranas su suvestine „Reikia dėmesio“. Skaičiai – tabular-nums iš body (ftdsk.css). --}}
@extends('admin.layout')

@section('title', __('admin.home.title'))

@section('content')
    <h1 class="title">{{ __('admin.home.title') }}</h1>

    <h2 class="label">{{ __('admin.home.attention') }}</h2>
    <ul class="rows">
        @foreach ($items as $item)
            <li class="rows__item">
                <a class="link" href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                <span @class(['muted' => $item['count'] === 0])>{{ $item['count'] }}</span>
            </li>
        @endforeach
    </ul>

    <h2 class="label">{{ __('admin.home.queues') }}</h2>
    <ul class="rows">
        @forelse ($queues as $queue => $depth)
            <li class="rows__item">
                <a class="link" href="{{ route('admin.jobs') }}">{{ $queue }}</a>
                <span>{{ $depth }}</span>
            </li>
        @empty
            <li class="rows__item">
                <a class="link" href="{{ route('admin.jobs') }}">{{ __('admin.home.queues_empty') }}</a>
                <span class="muted">{{ __('admin.table.none') }}</span>
            </li>
        @endforelse
    </ul>
@endsection
