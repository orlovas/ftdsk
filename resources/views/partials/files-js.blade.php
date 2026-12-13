{{-- public/js/files.js: vieną kartą puslapyje, nors jo reikia ir įkėlimui, ir atsisiuntimui. --}}
@once
<script src="{{ asset('js/files.js') }}?v={{ filemtime(public_path('js/files.js')) }}"></script>
@endonce
