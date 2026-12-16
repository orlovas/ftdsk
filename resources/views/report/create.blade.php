{{-- Pranešimas apie neteisėtą turinį (DSA 16 str., D-273). Laukai – 10-LEGAL-PACKAGE 6.2. Po pateikimo – tas pats puslapis su
     patvirtinimu (ir šlamštui: jis neįrašomas, bet atsakymas toks pat). novalidate: klaidas rodo serveris. --}}
@extends('layouts.app')

@section('title', __('ftdsk.report.title'))
@section('page-class', 'page--narrow')

@section('content')
    <h1 class="title">{{ __('ftdsk.report.title') }}</h1>

    @if ($sent)
        <p role="status">{{ __('ftdsk.report.sent') }}</p>
    @else
        <p>{{ __('ftdsk.report.lead') }}</p>

        <form class="form-contents stack" method="post" action="{{ route('report.store') }}" novalidate>
            @csrf
            <input type="hidden" name="started" value="{{ $started }}">
            <div hidden aria-hidden="true">
                <input name="{{ $honeypot }}" type="text" value="" tabindex="-1" autocomplete="off">
            </div>

            @error('form')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror

            <div class="stack stack--tight">
                <label class="label" for="report-url">{{ __('ftdsk.report.url') }}</label>
                <input class="field stack__field" id="report-url" name="url" type="text" inputmode="url" maxlength="2048" value="{{ old('url', $url) }}" required>
                @error('url')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <fieldset class="choices">
                <legend class="label">{{ __('ftdsk.report.category_label') }}</legend>
                <ul class="rows">
                    @foreach ($categories as $category)
                        <li class="rows__item">
                            <label class="choice__label">
                                <input type="radio" name="category" value="{{ $category->value }}" @checked(old('category') === $category->value)>
                                {{ $category->label() }}
                            </label>
                        </li>
                    @endforeach
                </ul>
                @error('category')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="stack stack--tight">
                <label class="label" for="report-explanation">{{ __('ftdsk.report.explanation') }}</label>
                <textarea class="field stack__field stack__field--text" id="report-explanation" name="explanation" rows="6" maxlength="{{ $explanationMax }}" required>{{ old('explanation') }}</textarea>
                @error('explanation')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="stack stack--tight">
                <label class="label" for="report-name">{{ __('ftdsk.report.name') }}</label>
                <input class="field stack__field" id="report-name" name="reporter_name" type="text" maxlength="200" value="{{ old('reporter_name') }}" autocomplete="name">
                @error('reporter_name')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="stack stack--tight">
                <label class="label" for="report-email">{{ __('ftdsk.report.email') }}</label>
                <p class="muted small">{{ __('ftdsk.report.email_hint') }}</p>
                <input class="field stack__field" id="report-email" name="reporter_email" type="email" maxlength="254" value="{{ old('reporter_email') }}" autocomplete="email">
                @error('reporter_email')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="choice__label">
                    <input type="checkbox" name="good_faith" value="1" @checked(old('good_faith'))>
                    {{ __('ftdsk.report.good_faith') }}
                </label>
                @error('good_faith')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button class="button" type="submit">{{ __('ftdsk.report.submit') }}</button>
        </form>
    @endif

    <p class="muted small">{{ __('ftdsk.report.contact', ['email' => $contact]) }}</p>
@endsection
