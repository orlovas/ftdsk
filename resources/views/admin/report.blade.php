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

    @if ($album !== null)
        <p><a class="link" href="{{ route('admin.albums.show', ['id' => $album->id]) }}">{{ __('admin.reports.open_album') }}</a></p>
        @include('admin._block', ['album' => $album, 'reportId' => $report->status === \App\Enums\ReportStatus::New ? $report->id : null, 'canBlock' => $canBlock, 'canUnblock' => $canUnblock])
    @endif

    @if ($report->decision_note !== null)
        <h2 class="label">{{ __('admin.reports.field.decision_note') }}</h2>
        <p class="prewrap">{{ $report->decision_note }}</p>
    @endif
@endsection
