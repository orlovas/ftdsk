@extends('layouts.app')

@section('title', __('invoice.list.title'))
@section('page-class', 'page--narrow')

@section('nav')
    @include('app._nav')
@endsection

{{-- ToS 5.7: visi paskyros dokumentai. Be PDF – ką tik išduotas: failą netrukus sukurs ftdsk:invoice-pdfs. --}}
@section('content')
    <h1 class="title">{{ __('invoice.list.title') }}</h1>
    @if ($invoices === [])
        <p class="muted">{{ __('invoice.list.empty') }}</p>
    @endif
    <ul class="rows">
        @foreach ($invoices as $invoice)
            <li class="rows__item">
                <span class="rows__main"><strong>{{ $invoice['number'] }}</strong><span class="muted small">{{ $invoice['about'] }}</span></span>
                @if ($invoice['url'] === null)
                    <span class="muted small">{{ __('invoice.list.preparing') }}</span>
                @else
                    <a class="link" href="{{ $invoice['url'] }}">{{ __('invoice.list.download') }}</a>
                @endif
            </li>
        @endforeach
    </ul>
@endsection
