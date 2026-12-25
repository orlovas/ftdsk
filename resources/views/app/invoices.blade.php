@extends('layouts.account-form')

@section('title', __('invoice.list.title'))
{{-- Išjungus pirkimą tarifo puslapis atsako 404, o sąskaitos lieka (ToS 5.7). --}}
@if (config('ftdsk.billing.enabled'))
    @section('back')
        <a class="link form__back" href="{{ route('app.billing') }}">{{ __('invoice.list.back') }}</a>
    @endsection
@endif

{{-- ToS 5.7: visi paskyros dokumentai. Be PDF – ką tik išduotas: failą netrukus sukurs ftdsk:invoice-pdfs. --}}
@section('form')
    @if ($invoices === [])
        <div class="form__notes">
            <p class="muted">{{ __('invoice.list.empty') }}</p>
        </div>
    @else
        <section class="form__group" aria-labelledby="invoices-all">
            <h2 class="form__label" id="invoices-all">{{ __('invoice.list.all') }}</h2>
            <ul class="rows form__content">
                @foreach ($invoices as $invoice)
                    @include('app._invoice-row')
                @endforeach
            </ul>
        </section>
    @endif
@endsection
