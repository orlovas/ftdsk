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
    @if ($orderUrl !== null)
        <a class="link" href="{{ $orderUrl }}">{{ __('ftdsk.albums.order.link') }}</a>
    @endif
    @if ($detailsUrl !== null)
        <a class="link" href="{{ $detailsUrl }}">{{ __('ftdsk.albums.details.title') }}</a>
    @endif
    @if ($access !== null)
        <a class="link" href="{{ $access['url'] }}">{{ $access['label'] }}</a>
    @endif
    @if ($photosUrl !== null)
        <a class="link" href="{{ $photosUrl }}">{{ __('ftdsk.albums.photos.title') }}</a>
        <a class="link" href="{{ $deleteUrl }}">{{ __('ftdsk.albums.trash.delete_album') }}</a>
    @endif
    @if ($rawUrl !== null)
        <a class="link" href="{{ $rawUrl }}">{{ __('ftdsk.raw.link') }}</a>
    @endif
    @if ($coverUrl !== null)
        <a class="link" href="{{ $coverUrl }}">{{ __('ftdsk.cover.link') }}</a>
    @endif
    @if ($guestsUrl !== null)
        <a class="link" href="{{ $guestsUrl }}">{{ __('guests.link') }}</a>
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
