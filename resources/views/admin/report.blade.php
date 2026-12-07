{{-- Vieno pranešimo apie turinį kortelė (D-273). Peržiūrą įrašo ReportController. Paaiškinimas – kaip parašyta, su eilučių lūžiais. --}}
@extends('admin.layout')

@section('title', __('admin.reports.card_title'))

@section('content')
    <h1 class="title">{{ __('admin.reports.card_title') }}</h1>

    <dl class="facts">
        @foreach ($fields as $label => $value)
            <dt class="label">{{ $label }}</dt>
            <dd>{{ $value }}</dd>
        @endforeach
    </dl>

    <h2 class="label">{{ __('admin.reports.field.explanation') }}</h2>
    <p class="prewrap">{{ $report->explanation }}</p>

    @if ($report->decision_note !== null)
        <h2 class="label">{{ __('admin.reports.field.decision_note') }}</h2>
        <p class="prewrap">{{ $report->decision_note }}</p>
    @endif
@endsection
