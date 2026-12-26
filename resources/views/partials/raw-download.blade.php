{{-- Visų RAW atsisiuntimas į aplanką (public/js/raw-download.js). $download – App\Support\RawDownloadScreen. --}}
<p class="muted" id="raw-download-unsupported" hidden>{{ __('ftdsk.gallery.raw.unsupported') }}</p>
<button @class(['button', 'button--outline' => $outline ?? false]) type="button" id="raw-download-start" hidden>{{ __('ftdsk.gallery.raw.start') }}</button>
<div class="split">
    <p id="raw-download-status" role="status"></p>
    <p class="muted"><span id="raw-download-count"></span> <span id="raw-download-bytes"></span></p>
</div>
<ul class="rows" id="raw-download-problems" hidden></ul>

<script type="application/json" id="raw-download-config">@json($download)</script>
@include('partials.files-js')
<script src="{{ asset('js/raw-download.js') }}?v={{ filemtime(public_path('js/raw-download.js')) }}"></script>
