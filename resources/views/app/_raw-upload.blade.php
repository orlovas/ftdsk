<div class="progress" id="raw-progress" hidden>
    <p class="figure" id="raw-count" aria-live="polite"></p>
    <div class="meter" id="raw-meter" role="progressbar" aria-label="{{ __('ftdsk.upload.meter') }}" aria-valuemin="0">
        <div class="meter__fill" id="raw-meter-fill"></div>
    </div>
    <div class="split">
        <p id="raw-status"></p>
        <p class="muted" id="raw-bytes"></p>
    </div>
    <p class="muted" id="raw-note"></p>
</div>

<p id="raw-message" role="status" hidden></p>
<p class="muted" id="raw-skipped"></p>
<a class="link" id="raw-refresh" href="{{ route('app.albums.raw', ['album' => $album->id]) }}" hidden>{{ __('ftdsk.raw.upload.refresh') }}</a>

<div id="raw-problems" hidden>
    <h3 class="label">{{ __('ftdsk.upload.problems') }}</h3>
    <ul class="rows" id="raw-problem-list"></ul>
</div>

<div class="drop" id="raw-drop">
    <p class="muted small">{{ __('ftdsk.raw.upload.hint', ['mb' => intdiv((int) config('ftdsk.raw.file_bytes'), 1024 * 1024)]) }}</p>
    <div class="actions form__actions">
        <label class="button">
            {{ __('ftdsk.upload.pick') }}
            <input class="visually-hidden" id="raw-pick" type="file" webkitdirectory multiple>
        </label>
        <label class="link">
            {{ __('ftdsk.upload.pick_files') }}
            <input class="visually-hidden" id="raw-pick-files" type="file" multiple>
        </label>
    </div>
</div>

<script type="application/json" id="raw-config">@json($upload)</script>
@include('partials.files-js')
<script src="{{ asset('js/raw.js') }}?v={{ filemtime(public_path('js/raw.js')) }}"></script>
