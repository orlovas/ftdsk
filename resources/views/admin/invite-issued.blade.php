{{-- W3: išduotas kvietimas. Nuoroda rodoma vieną kartą: šis puslapis – tiesioginis POST atsakymas, ne nukreipimas (D-209). --}}
@extends('admin.layout')

@section('title', __('admin.issue.done'))

@section('content')
    <h1 class="title">{{ __('admin.issue.done') }}</h1>

    <div class="form-contents">
        <label class="label" for="invite-link">{{ __('admin.issue.link') }}</label>
        <input class="field" id="invite-link" type="text" value="{{ $link }}" readonly aria-describedby="invite-link-once">
        <p class="muted small" id="invite-link-once">{{ __('admin.issue.link_once') }}</p>

        <p>{{ __('admin.invites.column.plan') }}: {{ $plan }}</p>
        <p>{{ __('admin.invites.column.expires') }}: {{ $expires ?? __('admin.table.none') }}</p>
        <p>{{ __('admin.issue.slug') }}: {{ $slug ?? __('admin.table.none') }}</p>

        <a class="link" href="{{ route('admin.invites') }}">{{ __('admin.issue.back') }}</a>
    </div>
@endsection
