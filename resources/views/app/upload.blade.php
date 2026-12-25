@extends('layouts.app')

@section('title', $title)
@section('page-class', 'page--upload')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <p class="muted" id="upload-album">{{ $title }}</p>
    @if ($blocked !== null)
        {{-- D-272: fotografas mato blokavimą ir priežastį, nuimti negali. --}}
        <p class="error prewrap" role="status">{{ $blocked }}</p>
    @endif
    @if ($links !== null)
        {{-- Visa kita – albumo ekrane. Prieiga (su PIN) ir čia: kol nuotraukų nėra ar jos keliamos, „albumas“ veda į šį puslapį.
             Naujame skirtuke, kaip #share-email: išėjus iš šio puslapio įkėlimas nutrūktų. --}}
        <div class="actions">
            <a class="link" href="{{ $links['album'] }}">{{ __('ftdsk.upload.album_link') }}</a>
            <a class="link" href="{{ $links['access'] }}" target="_blank" rel="noopener">{{ $links['accessLabel'] }}</a>
            <a class="link" href="{{ $links['guests'] }}" target="_blank" rel="noopener">{{ __('guests.link') }}</a>
            @if ($links['raw'] !== null)
                <a class="link" href="{{ $links['raw'] }}" target="_blank" rel="noopener">{{ __('ftdsk.raw.link') }}</a>
            @endif
        </div>
    @endif

    <div class="progress" id="upload-progress" hidden>
        <h1 class="figure" id="upload-count" aria-live="polite"></h1>
        <div class="meter" id="upload-meter" role="progressbar" aria-label="{{ __('ftdsk.upload.meter') }}" aria-valuemin="0">
            <div class="meter__fill" id="upload-meter-fill"></div>
        </div>
        <div class="split">
            <p id="upload-status"></p>
            <p class="muted" id="upload-bytes"></p>
        </div>
        <p class="muted" id="upload-note"></p>
    </div>

    <p id="upload-message" role="status" hidden></p>

    @if ($blocked === null)
        @include('app._share')
    @endif

    <div id="upload-problems" hidden>
        <h2 class="label">{{ __('ftdsk.upload.problems') }}</h2>
        <ul class="rows" id="upload-problem-list"></ul>
    </div>

    @if ($blocked === null)
        <div class="drop" id="upload-drop">
            <p class="title" id="upload-lead">{{ __('ftdsk.upload.drop') }}</p>
            <p class="muted">{{ __('ftdsk.upload.hint', ['mb' => $maxMegabytes]) }}</p>
            <label class="link">
                {{ __('ftdsk.upload.pick') }}
                <input class="visually-hidden" id="upload-pick" type="file" webkitdirectory multiple>
            </label>
            <label class="link">
                {{ __('ftdsk.upload.pick_files') }}
                <input class="visually-hidden" id="upload-pick-files" type="file" multiple>
            </label>
        </div>

        {{-- D-357: klausiama vieną kartą visai pačiai failų porcijai. --}}
        <dialog class="dialog" id="upload-choice" aria-labelledby="upload-choice-title">
            {{-- Ne <form>: niekas į serverį nesiunčiama, o forma be CSRF žetono atrodytų kaip spraga (ZAP 10202). --}}
            <div class="dialog__body">
                <h2 class="title" id="upload-choice-title"></h2>
                <p class="muted">{{ __('ftdsk.upload.choice.hint') }}</p>
                <button class="button" type="button" value="keep">{{ __('ftdsk.upload.choice.keep') }}</button>
                <button class="link link--button" type="button" value="replace">{{ __('ftdsk.upload.choice.replace') }}</button>
                <button class="link link--button" type="button" value="skip">{{ __('ftdsk.upload.choice.skip') }}</button>
            </div>
        </dialog>
    @endif

    @if ($blocked === null)
        <script type="application/json" id="upload-config">@json($config)</script>
        <script src="{{ asset('js/share.js') }}?v={{ filemtime(public_path('js/share.js')) }}"></script>
        <script src="{{ asset('vendor/uppy/uppy.min.js') }}"></script>
        <script src="{{ asset('js/files.js') }}?v={{ filemtime(public_path('js/files.js')) }}"></script>
        <script src="{{ asset('js/upload.js') }}?v={{ filemtime(public_path('js/upload.js')) }}"></script>
    @endif
@endsection
